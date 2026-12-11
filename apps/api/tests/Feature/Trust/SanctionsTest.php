<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\AdVisibility;
use App\Modules\Listings\Actions\Posting;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Trust\Contracts\Appeals;
use App\Modules\Trust\Contracts\DecisionChecks;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Contracts\Sanctions;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\DecisionCheck;
use App\Modules\Trust\Models\Sanction;
use App\Shared\Audit\AuditEntry;
use App\Shared\Http\ApiException;
use Illuminate\Validation\ValidationException;

/**
 * Sanctions and strikes (K-2-21, MODERATION.md §4): staff warn, suspend and ban under a published
 * rule with a reason; Trust blocks new ads when strikes reach a threshold and suspends after a
 * severe removal. The account follows the sanctions in force: signed out, unable to sign in, its
 * ads off the site while it is not active.
 */
function liveAdOfSeller(User $seller, array $state = []): Listing
{
    return Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(30), ...$state]);
}

/** A return or removal by staff, as the moderation console makes it. */
function decideAgainst(User $seller, string $rule = 'P06'): Listing
{
    $ad = sentForReview($seller, ['title' => 'Item '.random_int(1, 1_000_000)]);
    app(Moderation::class)->remove($ad->public_id, staffMember(StaffRole::Moderator)->id, $rule, 'Copies of branded goods are not allowed here.');

    return $ad->refresh();
}

beforeEach(function (): void {
    $this->moderator = staffMember(StaffRole::Moderator);
});

it('suspends a member for some days: signed out, unable to sign in, ads off the site, back on the date', function (): void {
    signInMemberByCode()->assertOk();
    $member = User::query()->orderByDesc('id')->firstOrFail();
    $ad = liveAdOfSeller($member);

    app(Sanctions::class)->suspend($member->id, $this->moderator->id, 'F01', 'Asked three buyers for an advance before viewing.', 7);

    expect($member->refresh()->status->value)->toBe('suspended')
        ->and(AdVisibility::of($ad->refresh()))->toBe(AdVisibility::Hidden)
        ->and(AuditEntry::query()->where('action', 'trust.sanction.suspended')->where('actor_id', $this->moderator->id)->exists())->toBeTrue();
    // Signed out on the device they were using, and refused at sign-in.
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertUnauthorized();
    signInMemberByCode()->assertForbidden()->assertJsonPath('error.code', 'account_closed');
    $this->postJson("/api/v1/ads/{$ad->public_id}/contact", ['kind' => 'phone'])->assertNotFound();

    $this->travel(8)->days();
    $this->artisan('trust:end-sanctions')->assertSuccessful();

    expect($member->refresh()->status->value)->toBe('active')
        ->and($ad->refresh()->held_at)->toBeNull()
        ->and(AdVisibility::of($ad))->toBe(AdVisibility::Public)
        ->and(AuditEntry::query()->where('action', 'trust.sanction.ended')->exists())->toBeTrue();
    signInMemberByCode()->assertOk();
});

it('bans a member until lifted, and lifting needs a reason', function (): void {
    $member = User::factory()->withPhone()->create();
    $ad = liveAdOfSeller($member);
    $admin = staffMember(StaffRole::Administrator);

    app(Sanctions::class)->ban($member->id, $admin->id, 'A03', 'Opened this account after the ban of account 2041.');
    $ban = Sanction::query()->sole();
    expect($member->refresh()->status->value)->toBe('banned')
        ->and($ban->ends_at)->toBeNull()
        ->and(fn () => app(Sanctions::class)->lift($ban->id, $admin->id, 'Mistake'))->toThrow(ValidationException::class);

    app(Sanctions::class)->lift($ban->id, $admin->id, 'The other account was a different person, checked by phone.');

    expect($member->refresh()->status->value)->toBe('active')
        ->and($ad->refresh()->held_at)->toBeNull()
        ->and(fn () => app(Sanctions::class)->lift($ban->id, $admin->id, 'Lifting a second time, by mistake.'))
        ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('sanction_not_active'));
});

it('keeps an account suspended while another suspension is still in force', function (): void {
    $member = User::factory()->withPhone()->create();
    app(Sanctions::class)->suspend($member->id, $this->moderator->id, 'F01', 'Asked for an advance before viewing.', 7);
    app(Sanctions::class)->suspend($member->id, $this->moderator->id, 'A01', 'Threatened a buyer in a message.', null);
    $first = Sanction::query()->orderBy('id')->first();

    app(Sanctions::class)->lift((int) $first?->id, $this->moderator->id, 'The buyer withdrew the complaint about the advance.');

    expect($member->refresh()->status->value)->toBe('suspended');
});

it('records a warning and changes nothing else', function (): void {
    $member = User::factory()->withPhone()->create();
    $ad = liveAdOfSeller($member);

    app(Sanctions::class)->warn($member->id, $this->moderator->id, 'A01', 'Rude to a buyer in chat; first time.');

    expect(Sanction::query()->sole()->type->value)->toBe('warning')
        ->and($member->refresh()->status->value)->toBe('active')
        ->and($ad->refresh()->held_at)->toBeNull()
        ->and(app(Sanctions::class)->of($member->id)[0]->active())->toBeFalse();
});

it('asks for a rule for what cannot be published or for the account, a reason, and a sensible length', function (): void {
    $member = User::factory()->withPhone()->create();

    expect(fn () => app(Sanctions::class)->suspend($member->id, $this->moderator->id, 'C04', 'Photos showed a phone number again.', 7))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('rule_code'))
        ->and(fn () => app(Sanctions::class)->warn($member->id, $this->moderator->id, 'A01', 'Rude'))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('reason'))
        ->and(fn () => app(Sanctions::class)->suspend($member->id, $this->moderator->id, 'A01', 'Threatened a buyer in a message.', 400))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('days'))
        ->and(Sanction::query()->count())->toBe(0);
});

it('blocks new ads at 3 strikes, and an appeal that succeeds takes the strike and the block away', function (): void {
    signInMemberByCode()->assertOk();
    $member = User::query()->orderByDesc('id')->firstOrFail();
    decideAgainst($member);
    decideAgainst($member);
    expect(app(Sanctions::class)->strikes($member->id)->count())->toBe(2)
        ->and($member->refresh()->posting_blocked_until)->toBeNull();

    $third = decideAgainst($member);

    expect(app(Sanctions::class)->strikes($member->id)->count())->toBe(3)
        ->and($member->refresh()->posting_blocked_until?->toDateString())->toBe(now()->addDays(7)->toDateString())
        ->and($member->status->value)->toBe('active');
    $this->withHeaders(fromWebsite())->getJson('/api/v1/posting/quote?category=cars')->assertForbidden()
        ->assertJsonPath('error.code', 'posting_blocked')
        ->assertJsonPath('error.message', fn (string $message) => str_starts_with($message, 'You cannot post new ads until'));

    app(Appeals::class)->send($third->public_id, $member->id, 'These are original shoes; the receipt is in photo 2.');
    app(Appeals::class)->overturn(Appeal::query()->sole()->id, staffMember(StaffRole::Moderator)->id, 'The receipt shows they are original.');

    expect(app(Sanctions::class)->strikes($member->id)->count())->toBe(2)
        ->and($member->refresh()->posting_blocked_until)->toBeNull();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/posting/quote?category=cars')->assertOk();
});

it('takes the live ads off the site at 5 strikes for 30 days, tells the member, and brings them back', function (): void {
    signInMemberByCode()->assertOk();
    $member = User::query()->orderByDesc('id')->firstOrFail();
    $ad = liveAdOfSeller($member, ['expires_at' => now()->addDays(60)]);
    foreach (range(1, 4) as $ignored) {
        decideAgainst($member);
    }
    // At 3 and 4 strikes: no new ads, but the live ad stays.
    expect(AdVisibility::of($ad->refresh()))->toBe(AdVisibility::Public);

    decideAgainst($member);

    expect($member->refresh()->posting_blocked_until?->toDateString())->toBe(now()->addDays(30)->toDateString())
        ->and($member->status->value)->toBe('active')
        ->and(AdVisibility::of($ad->refresh()))->toBe(AdVisibility::Hidden)
        // Held, not changed: its status and history are as they were.
        ->and($ad->status)->toBe(ListingStatus::Live)
        ->and(Sanction::query()->where('pauses_ads', true)->sole()->ends_at?->toDateString())->toBe(now()->addDays(30)->toDateString())
        ->and(AuditEntry::query()->where('action', 'trust.sanction.posting_blocked')->latest('id')->first()?->after)->toMatchArray(['pauses_ads' => true]);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('data.0.type', 'ads_paused');
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/listings/{$ad->public_id}")->assertOk()->assertJsonPath('data.held', true);

    $this->travel(31)->days();
    $this->artisan('trust:end-sanctions')->assertSuccessful();

    expect(AdVisibility::of($ad->refresh()))->toBe(AdVisibility::Public);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('data.0.type', 'ads_back');
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/listings/{$ad->public_id}")->assertOk()->assertJsonPath('data.held', false);
});

it('counts only major and severe rules, for 180 days, and asks for a ban review at 6', function (): void {
    $member = User::factory()->withPhone()->create();
    $minor = sentForReview($member, ['title' => 'Phone in photo']);
    app(Moderation::class)->returnToSeller($minor->public_id, $this->moderator->id, 'C04', 'Photo 3 shows a phone number; take it out.');
    expect(app(Sanctions::class)->strikes($member->id)->count())->toBe(0);

    foreach (range(1, 6) as $ignored) {
        decideAgainst($member);
    }
    expect(app(Sanctions::class)->strikes($member->id)->banReview)->toBeTrue();

    $this->travel(181)->days();
    expect(app(Sanctions::class)->strikes($member->id)->count())->toBe(0);
});

it('suspends the account at once after a severe removal, and a confirmed second look keeps it so', function (): void {
    $member = User::factory()->withPhone()->create();
    $other = liveAdOfSeller($member);
    $ad = sentForReview($member, ['title' => 'Air gun']);

    app(Moderation::class)->remove($ad->public_id, $this->moderator->id, 'P01', 'Air guns are not allowed on Marketeka.');

    $suspension = Sanction::query()->where('type', 'suspension')->sole();
    expect($suspension->staff_id)->toBeNull()
        ->and($suspension->decision_id)->not->toBeNull()
        ->and($member->refresh()->status->value)->toBe('suspended')
        ->and($other->refresh()->held_at)->not->toBeNull();

    // Confirmed: the suspension stays, until someone who may ban decides (D19).
    app(DecisionChecks::class)->confirm(DecisionCheck::query()->sole()->id, staffMember(StaffRole::Moderator)->id);
    expect($member->refresh()->status->value)->toBe('suspended')
        ->and($suspension->refresh()->lifted_at)->toBeNull();
});

it('refuses to post for an account that is not active, even past the sign-out', function (): void {
    $member = User::factory()->withPhone()->suspended()->create();

    expect(fn () => app(Posting::class)->quote($member->id, 'cars', null))
        ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('account_restricted'));
});
