<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingPriceChange;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\Audit\AuditEntry;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/**
 * The life of an ad (K-2-01, 11 §5): who may move it where, the dates that go with each move, the
 * append-only histories, the audit of staff decisions (BR6, BR7), and expiry (BR3).
 */
function machine(): ListingStateMachine
{
    return app(ListingStateMachine::class);
}

function sellerAd(ListingStatus $status = ListingStatus::Draft, string $category = 'cars'): Listing
{
    $seller = User::factory()->withPhone()->create();

    return Listing::factory()->in($category)->status($status)->state(['user_id' => $seller->id])->create();
}

it('takes an ad from draft to live and records who did what', function (): void {
    $this->freezeSecond();
    Event::fake([ListingStatusChanged::class]);
    $ad = sellerAd();

    machine()->submit($ad, $ad->user_id);
    app(ListingLifecycle::class)->approve($ad->public_id, staffId: 7);

    $ad->refresh();
    expect($ad->status)->toBe(ListingStatus::Live)
        ->and($ad->published_at?->equalTo(now()))->toBeTrue()
        ->and($ad->expires_at?->equalTo(now()->addDays(60)))->toBeTrue() // cars: 60 days (BR3)
        ->and($ad->statusHistory->map(fn (ListingStatusChange $c) => [$c->from_status?->value, $c->to_status->value, $c->actor_type->value, $c->actor_id])->all())
        ->toBe([['draft', 'pending_review', 'user', $ad->user_id], ['pending_review', 'live', 'staff', 7]]);

    Event::assertDispatched(ListingStatusChanged::class, fn (ListingStatusChanged $e) => $e->to === ListingStatus::Live && $e->publicId === $ad->public_id);
    expect(AuditEntry::query()->where('action', 'listings.listing.approved')->sole()->actor_id)->toBe(7);
});

it('runs rentals for 30 days', function (): void {
    $this->freezeSecond();
    $ad = sellerAd(ListingStatus::PendingReview, 'houses-rent');

    app(ListingLifecycle::class)->approve($ad->public_id, 1);

    expect($ad->fresh()?->expires_at?->equalTo(now()->addDays(30)))->toBeTrue();
});

it('returns an ad with a published rule and a reason, and the seller can resubmit it', function (): void {
    $ad = sellerAd(ListingStatus::PendingReview);

    expect(fn () => app(ListingLifecycle::class)->returnToSeller($ad->public_id, 3, 'bad', 'short'))
        ->toThrow(fn (ValidationException $e) => expect(array_keys($e->errors()))->toBe(['rule_code', 'reason']));

    app(ListingLifecycle::class)->returnToSeller($ad->public_id, 3, 'C04', 'The price in the title does not match the price field.');
    $change = ListingStatusChange::query()->latest('id')->firstOrFail();
    expect($change->rule_code)->toBe('C04')->and($change->note)->toContain('price in the title');

    machine()->submit($ad->fresh() ?? $ad, $ad->user_id);
    expect($ad->fresh()?->status)->toBe(ListingStatus::PendingReview)
        ->and(AuditEntry::query()->where('action', 'listings.listing.returned')->sole()->reason)->toContain('price in the title');
});

it('lets a seller pause, resume, sell and renew, and keeps the end date when resuming', function (): void {
    $this->freezeSecond();
    $ad = sellerAd(ListingStatus::PendingReview);
    app(ListingLifecycle::class)->approve($ad->public_id, 1);
    $ends = $ad->fresh()?->expires_at;

    $this->travel(10)->days();
    machine()->pause($ad, $ad->user_id);
    machine()->resume($ad, $ad->user_id);
    expect($ad->fresh()?->expires_at?->equalTo($ends))->toBeTrue();

    $this->travel(51)->days();
    expect(app(ListingLifecycle::class)->expireDue())->toBe(1)
        ->and($ad->fresh()?->status)->toBe(ListingStatus::Expired);

    machine()->renew($ad, $ad->user_id);
    $ad->refresh();
    expect($ad->status)->toBe(ListingStatus::Live)
        ->and($ad->renewed_count)->toBe(1)
        ->and($ad->expires_at?->equalTo(now()->addDays(60)))->toBeTrue();

    machine()->markSold($ad, $ad->user_id);
    expect($ad->fresh()?->sold_at)->not->toBeNull()
        ->and(fn () => machine()->renew($ad, $ad->user_id))->toThrow(ApiException::class); // sold is final
});

it('refuses moves that are not allowed, and moves by anyone but the seller', function (): void {
    $ad = sellerAd(ListingStatus::Draft);
    $other = User::factory()->create();

    expect(fn () => machine()->markSold($ad, $ad->user_id))->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('listing_move_not_allowed'))
        ->and(fn () => machine()->submit($ad, $other->id))->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('not_found'))
        ->and(fn () => app(ListingLifecycle::class)->approve($ad->public_id, 1))->toThrow(ApiException::class) // not submitted
        ->and(fn () => app(ListingLifecycle::class)->approve('01NOTANAD0000000000000000', 1))->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('not_found'))
        ->and($ad->fresh()?->status)->toBe(ListingStatus::Draft)
        ->and(ListingStatusChange::query()->count())->toBe(0);
});

it('does not resume a paused ad whose time is up: it expires, and the seller renews it', function (): void {
    $ad = sellerAd(ListingStatus::PendingReview);
    app(ListingLifecycle::class)->approve($ad->public_id, 1);
    machine()->pause($ad, $ad->user_id);

    $this->travel(61)->days();
    expect(fn () => machine()->resume($ad, $ad->user_id))->toThrow(ApiException::class);

    $this->artisan('listings:expire')->expectsOutput('Expired: 1')->assertSuccessful();
    expect($ad->fresh()?->status)->toBe(ListingStatus::Expired);
});

it('lets staff remove an ad at any stage before it is sold, with a rule', function (): void {
    $ad = sellerAd(ListingStatus::PendingReview);
    app(ListingLifecycle::class)->approve($ad->public_id, 1);

    app(ListingLifecycle::class)->remove($ad->public_id, 2, 'P01', 'An imitation firearm, which the rules do not allow.');

    expect($ad->fresh()?->status)->toBe(ListingStatus::Removed)
        ->and(fn () => app(ListingLifecycle::class)->remove($ad->public_id, 2, 'P01', 'Removed twice by mistake here.'))->toThrow(ApiException::class);
});

it('keeps every price, and never changes a history row', function (): void {
    $ad = sellerAd();
    $ad->update(['price_minor' => 470_000_000]);
    $ad->update(['title' => 'Toyota Axio 2017, one owner']); // not a price change

    expect(ListingPriceChange::query()->where('listing_id', $ad->id)->pluck('price_minor')->all())->toBe([485_000_000, 470_000_000]);

    machine()->submit($ad, $ad->user_id);
    $change = ListingStatusChange::query()->sole();
    expect(fn () => $change->forceFill(['note' => 'x'])->save())->toThrow(LogicException::class)
        ->and(fn () => ListingStatusChange::query()->delete())->toThrow(LogicException::class)
        ->and(fn () => ListingPriceChange::query()->update(['price_minor' => 1]))->toThrow(LogicException::class);
});

it('keeps private values encrypted at rest', function (): void {
    $ad = sellerAd();
    $ad->update(['private_values' => ['chassis_number' => 'NZE161-1234567']]);

    $raw = (string) DB::table('listings')->where('id', $ad->id)->value('private_values');
    expect($raw)->not->toContain('NZE161')
        ->and($ad->fresh()?->private_values)->toBe(['chassis_number' => 'NZE161-1234567']);
});
