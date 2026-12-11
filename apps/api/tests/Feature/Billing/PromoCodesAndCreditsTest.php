<?php

declare(strict_types=1);

use App\Modules\Billing\Actions\BillingPersonalData;
use App\Modules\Billing\Actions\EloquentCredits;
use App\Modules\Billing\Actions\PlaceOrder;
use App\Modules\Billing\Contracts\Credits;
use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\PromoCodes;
use App\Modules\Billing\Contracts\PromoTerms;
use App\Modules\Billing\Models\CreditGrant;
use App\Modules\Billing\Models\CreditTransaction;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Price;
use App\Modules\Billing\Models\Product;
use App\Modules\Billing\Models\PromoCode;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Actions\NoticeText;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\Audit\AuditEntry;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Page;

uses(RefreshDatabase::class);

/** A boost's price in force since yesterday, for every ad. */
function promoPrice(string $code, int $rupees): void
{
    Price::query()->create([
        'product_id' => Product::query()->where('code', $code)->value('id'),
        'amount_minor' => $rupees * 100,
        'currency' => 'LKR',
        'effective_from' => now()->subDay(),
    ]);
}

/** A live ad of its own seller. */
function promoAd(?User $seller = null): Listing
{
    return Listing::factory()->create([
        'user_id' => ($seller ?? User::factory()->create())->id, 'status' => ListingStatus::Live,
        'published_at' => now()->subDay(), 'expires_at' => now()->addDays(59),
    ]);
}

/**
 * A code published by an administrator, open from today.
 *
 * @param  array<string, mixed>  $terms
 */
function publishCode(array $terms = []): PromoCode
{
    $data = app(PromoCodes::class)->create(new PromoTerms(...[
        'code' => 'AVURUDU25',
        'percentOff' => 25,
        'amountOffRupees' => null,
        'products' => null,
        'startsAt' => CarbonImmutable::now()->subMinute(),
        'endsAt' => null,
        'maxUses' => null,
        'perMember' => 1,
        'note' => 'Avurudu on Facebook',
        ...$terms,
    ]), staffMember(StaffRole::Administrator)->id, 'Avurudu campaign for sellers');

    return PromoCode::query()->findOrFail($data->id);
}

function orderBoost(Listing $ad, string $product, ?string $promo = null, bool $credit = false, ?string $key = null): Order
{
    $placement = app(AdPlacements::class)->find($ad->public_id) ?? throw new RuntimeException('no ad');

    return app(PlaceOrder::class)->boost($ad->user_id, $placement, $product, $key ?? (string) Str::ulid(), promoCode: $promo, useCredit: $credit);
}

function promoError(Closure $call): string
{
    try {
        $call();
    } catch (ApiException $e) {
        return $e->errorCode;
    }

    return 'none';
}

it('publishes a code with fixed terms, audited, and refuses bad ones', function (): void {
    $code = publishCode(['code' => ' avurudu 25 ', 'products' => ['bump', 'urgent_7d'], 'maxUses' => 100]);

    expect($code->code)->toBe('AVURUDU25')
        ->and($code->products)->toBe(['bump', 'urgent_7d'])
        ->and(AuditEntry::query()->where('action', 'billing.promo.created')->sole()->reason)->toBe('Avurudu campaign for sellers');

    expect(fn () => $code->update(['percent_off' => 90]))->toThrow(LogicException::class)
        ->and(fn () => $code->delete())->toThrow(LogicException::class);

    $errors = null;
    try {
        publishCode(['code' => 'A', 'percentOff' => 25, 'amountOffRupees' => 100, 'products' => ['nothing'], 'perMember' => 0]);
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }
    expect($errors)->toHaveKeys(['code', 'discount', 'products', 'per_member']);

    expect(fn () => publishCode())->toThrow(ValidationException::class);
});

it('takes a percentage off, rounded down to the rupee, or an amount, never more than the price', function (): void {
    promoPrice('urgent_7d', 499);
    $ad = promoAd();
    publishCode(['code' => 'QUARTER', 'percentOff' => 25]);
    publishCode(['code' => 'BIGOFF', 'percentOff' => null, 'amountOffRupees' => 1000]);

    $quarter = app(PromoCodes::class)->check($ad->user_id, 'quarter', 'urgent_7d', 49_900);
    expect($quarter->discountMinor)->toBe(12_400)->and($quarter->totalMinor)->toBe(37_500);

    $order = orderBoost($ad, 'urgent_7d', 'QUARTER');
    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($order->discount_minor)->toBe(12_400)
        ->and($order->total_minor)->toBe(37_500)
        ->and($order->offer)->toBe(OrderOffer::PromoCode)
        ->and($order->promo_code_id)->toBe(PromoCode::query()->where('code', 'QUARTER')->value('id'));

    // All of it off: nothing to pay, so it is delivered at once, with nothing in the ledger.
    $free = orderBoost(promoAd(), 'urgent_7d', 'BIGOFF');
    expect($free->status)->toBe(OrderStatus::Paid)
        ->and($free->total_minor)->toBe(0)
        ->and(Listing::query()->findOrFail($free->items()->value('listing_id'))->urgent_until)->not->toBeNull()
        ->and(LedgerEntry::query()->where('order_id', $free->id)->exists())->toBeFalse();
});

it('refuses a code that is unknown, closed, not for the product, used up or already used', function (): void {
    promoPrice('bump', 300);
    promoPrice('urgent_7d', 500);
    $ad = promoAd();
    $other = promoAd();
    publishCode(['code' => 'BUMPONLY', 'products' => ['bump'], 'maxUses' => 2]);
    publishCode(['code' => 'LATER', 'startsAt' => CarbonImmutable::now()->addDays(3)]);
    $stopped = publishCode(['code' => 'STOPPED']);
    app(PromoCodes::class)->stop($stopped->id, staffMember(StaffRole::Administrator)->id, 'The post was taken down');

    expect(promoError(fn () => orderBoost($ad, 'bump', 'NOSUCH')))->toBe('promo_unknown')
        ->and(promoError(fn () => orderBoost($ad, 'bump', 'LATER')))->toBe('promo_closed')
        ->and(promoError(fn () => orderBoost($ad, 'bump', 'STOPPED')))->toBe('promo_closed')
        ->and(promoError(fn () => orderBoost($ad, 'urgent_7d', 'BUMPONLY')))->toBe('promo_not_for_product')
        ->and(promoError(fn () => orderBoost($ad, 'bump', 'BUMPONLY', credit: true)))->toBe('promo_with_credit');

    orderBoost($ad, 'bump', 'BUMPONLY');
    expect(promoError(fn () => orderBoost($ad, 'bump', 'BUMPONLY')))->toBe('promo_already_used');

    $second = orderBoost($other, 'bump', 'BUMPONLY');
    expect(promoError(fn () => orderBoost(promoAd(), 'bump', 'BUMPONLY')))->toBe('promo_used_up');

    // An order that never got paid gives its use back.
    $second->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => now()]);
    expect(orderBoost(promoAd(), 'bump', 'BUMPONLY')->promo_code_id)->not->toBeNull()
        ->and(AuditEntry::query()->where('action', 'billing.promo.stopped')->sole()->reason)->toBe('The post was taken down');
});

it('gives a member free boosts, tells them, and spends one at checkout instead of payment', function (): void {
    promoPrice('bump', 300);
    $ad = promoAd();
    $staff = staffMember(StaffRole::Administrator);

    $credit = app(Credits::class)->give($ad->user_id, 'bump', 2, 30, $staff->id, 'Sorry for the outage last week');
    expect($credit->left)->toBe(2)
        ->and(AuditEntry::query()->where('action', 'billing.credit.granted')->sole()->reason)->toBe('Sorry for the outage last week')
        ->and(app(Credits::class)->left($ad->user_id, 'bump'))->toBe(2);

    $notice = MemberNotification::query()->where('user_id', $ad->user_id)->where('type', 'credits_given')->sole();
    expect(app(NoticeText::class)->of(NoticeType::CreditsGiven, $notice->data, Locale::English)['text'])->toContain('You have 2 free boosts')
        ->and(app(NoticeText::class)->of(NoticeType::CreditsGiven, $notice->data, Locale::Sinhala)['title'])->toBe('ඔබේ දැන්වීම් සඳහා නොමිලේ ප්‍රවර්ධන');

    $order = orderBoost($ad, 'bump', credit: true);
    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->offer)->toBe(OrderOffer::Credit)
        ->and($order->discount_minor)->toBe(30_000)
        ->and($order->total_minor)->toBe(0)
        ->and(app(Credits::class)->left($ad->user_id, 'bump'))->toBe(1)
        ->and(CreditTransaction::query()->where('order_id', $order->id)->sole()->units)->toBe(-1);

    // Given back once when the order is refunded (K-6-11).
    expect(app(EloquentCredits::class)->giveBack($order->id))->toBeTrue()
        ->and(app(EloquentCredits::class)->giveBack($order->id))->toBeFalse()
        ->and(app(Credits::class)->left($ad->user_id, 'bump'))->toBe(2);

    // None for another boost, and none once they have expired.
    expect(promoError(fn () => orderBoost($ad, 'urgent_7d', credit: true)))->toBe('no_credit');
    $this->travel(31)->days();
    expect(promoError(fn () => orderBoost($ad, 'bump', credit: true)))->toBe('no_credit')
        ->and(app(Credits::class)->available($ad->user_id))->toBe([]);

    expect(fn () => app(Credits::class)->give($ad->user_id, 'plan_pro_1m', 50, 999, $staff->id, 'short'))->toThrow(ValidationException::class);
});

it('gives the launch credits once, when a member\'s ad first goes live, while the flag is on and some are left', function (): void {
    config(['billing.launch_credits.members' => 2]);
    $live = fn (Listing $ad) => event(new ListingStatusChanged($ad->id, $ad->public_id, $ad->user_id, ListingStatus::PendingReview, ListingStatus::Live));
    $first = promoAd();

    $live($first);
    expect(CreditGrant::query()->count())->toBe(0);

    config(['features.launch_credits.default' => true]);
    $live($first);
    $live(promoAd(User::query()->findOrFail($first->user_id)));
    expect(app(Credits::class)->left($first->user_id, 'bump'))->toBe(2)
        ->and(app(Credits::class)->left($first->user_id, 'urgent_7d'))->toBe(1)
        ->and(CreditGrant::query()->where('user_id', $first->user_id)->count())->toBe(2)
        ->and(MemberNotification::query()->where('user_id', $first->user_id)->where('type', 'credits_given')->count())->toBe(1);

    $second = promoAd();
    $third = promoAd();
    $live($second);
    $live($third);
    expect(CreditGrant::query()->where('user_id', $second->user_id)->exists())->toBeTrue()
        ->and(CreditGrant::query()->where('user_id', $third->user_id)->exists())->toBeFalse();
});

it('lists a member\'s free boosts for them, and puts them in their copy of their data', function (): void {
    signInMemberByCode()->assertOk();
    $member = User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();
    app(Credits::class)->give($member->id, 'urgent_7d', 1, 10, staffMember(StaffRole::Administrator)->id, 'A thank you for the feedback');

    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/credits')->assertOk()
        ->assertJsonPath('data.0.product', 'urgent_7d')
        ->assertJsonPath('data.0.left', 1)
        ->assertJsonPath('data.0.source', 'staff');

    expect(app(BillingPersonalData::class)->export($member->id)['credits'][0]['product'])->toBe('urgent_7d');
});

it('lets administrators publish and stop codes in the back office, and keeps others out', function (): void {
    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/billing/promos')->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/billing/promos')->assertOk()->assertInertia(fn (Page $page) => $page->component('billing/Promos')->has('codes.rows', 0));

    $this->post('/staff/billing/promos', ['code' => 'x', 'kind' => 'percent', 'value' => 10, 'starts_on' => now()->format('Y-m-d'), 'per_member' => 1, 'note' => 'Test', 'reason' => 'For the launch week'])->assertRedirect();
    expect(staffErrorsOn('/staff/billing/promos'))->toHaveKey('code');

    $this->post('/staff/billing/promos', [
        'code' => 'LAUNCH50', 'kind' => 'amount', 'value' => 50, 'products' => ['bump'], 'starts_on' => now('Asia/Colombo')->format('Y-m-d'),
        'ends_on' => now('Asia/Colombo')->addDays(13)->format('Y-m-d'), 'max_uses' => 500, 'per_member' => 1, 'note' => 'Launch week', 'reason' => 'For the launch week',
    ])->assertRedirect('/staff/billing/promos');

    $code = PromoCode::query()->sole();
    expect($code->amount_off_minor)->toBe(5_000)
        ->and($code->ends_at?->setTimezone('Asia/Colombo')->format('H:i'))->toBe('00:00');

    $this->get('/staff/billing/promos')->assertInertia(fn (Page $page) => $page
        ->where('codes.rows.0.code', 'LAUNCH50')
        ->where('codes.rows.0.state', 'open')
        ->where('codes.rows.0.max_uses', 500));

    $this->post("/staff/billing/promos/{$code->id}/stop", ['reason' => 'Too soon'])->assertRedirect();
    expect($code->refresh()->stopped_at)->toBeNull();
    $this->post("/staff/billing/promos/{$code->id}/stop", ['reason' => 'The campaign ended early'])->assertRedirect('/staff/billing/promos');
    expect($code->refresh()->stopped_at)->not->toBeNull();
});

it('shows a member\'s free boosts on their page, and lets administrators give some', function (): void {
    $member = User::factory()->create(['display_name' => 'Kamala']);
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get("/staff/members/{$member->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page->where('credits', null));
    $this->post("/staff/members/{$member->public_id}/credits", ['product' => 'bump', 'units' => 1, 'days' => 30, 'reason' => 'A thank you gift'])->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->post("/staff/members/{$member->public_id}/credits", ['product' => 'bump', 'units' => 3, 'days' => 30, 'reason' => 'A thank you gift'])
        ->assertRedirect("/staff/members/{$member->public_id}");

    $this->get("/staff/members/{$member->public_id}")->assertInertia(fn (Page $page) => $page
        ->has('credits.items', 1)
        ->where('credits.items.0.left', 3)
        ->where('credits.items.0.source', 'staff')
        ->where('credits.items.0.reason', 'A thank you gift'));
});
