<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Trust\Contracts\Appeals;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Models\Appeal;
use App\Shared\Audit\AuditEntry;
use App\Shared\Http\ApiException;
use Illuminate\Testing\TestResponse;

/**
 * Appeals (K-2-19; data/policy APPEALS): a seller appeals a return or removal once, within 14
 * days, unless its rule is not appealed this way (L01, A02). A different staff member decides:
 * uphold, with a sentence the seller reads, or overturn, and the ad goes live.
 */
const APPEAL_TEXT = 'These are original shoes from the brand shop; the receipt is in photo 2.';

function decidedAd(User $seller, string $how = 'remove', string $rule = 'P06', ?int $staffId = null): Listing
{
    $ad = sentForReview($seller);
    $staffId ??= staffMember(StaffRole::Moderator)->id;
    $how === 'remove'
        ? app(Moderation::class)->remove($ad->public_id, $staffId, $rule, 'Copies of branded goods are not allowed here.')
        : app(Moderation::class)->returnToSeller($ad->public_id, $staffId, $rule, 'Photo 3 shows a phone number; take it out.');

    return $ad->refresh();
}

function appealFor(Listing $ad, ?string $text = APPEAL_TEXT): TestResponse
{
    return $text === null
        ? test()->withHeaders(fromWebsite())->getJson("/api/v1/me/listings/{$ad->public_id}/appeal")
        : test()->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$ad->public_id}/appeal", ['text' => $text]);
}

beforeEach(function (): void {
    signInMemberByCode()->assertOk();
    $this->me = User::query()->orderByDesc('id')->firstOrFail();
});

it('lets a seller appeal a removal once, within 14 days, and shows where the appeal is', function (): void {
    // The deadline is the decision's time plus 14 days: the same second as "now" only with time held still.
    $this->freezeTime();
    $ad = decidedAd($this->me);

    appealFor($ad, null)->assertOk()
        ->assertJsonPath('data.can_appeal', true)
        ->assertJsonPath('data.until', now()->addDays(14)->toIso8601ZuluString())
        ->assertJsonPath('data.appeal', null);

    appealFor($ad, 'It is fine.')->assertUnprocessable()->assertJsonPath('error.fields.text.0', 'Please say why the decision is wrong, in 20 to 1000 characters.');

    appealFor($ad)->assertOk()
        ->assertJsonPath('data.can_appeal', false)
        ->assertJsonPath('data.appeal.status', 'open')
        ->assertJsonPath('data.appeal.text', APPEAL_TEXT);

    appealFor($ad)->assertStatus(409)
        ->assertJsonPath('error.code', 'appeal_not_allowed')
        ->assertJsonPath('error.message', 'You have already appealed this decision.');

    expect(AuditEntry::query()->where('action', 'trust.appeal.sent')->where('actor_type', 'user')->where('actor_id', $this->me->id)->exists())->toBeTrue();
});

it('says why a decision cannot be appealed: too late, a rule appealed another way, or nothing stands', function (): void {
    $late = decidedAd($this->me);
    $legal = decidedAd($this->me, rule: 'L01');
    $approved = sentForReview($this->me);
    app(Moderation::class)->approve($approved->public_id, staffMember(StaffRole::Moderator)->id);
    $this->travel(15)->days();

    appealFor($late, null)->assertOk()->assertJsonPath('data.can_appeal', false)->assertJsonPath('data.closed_because', 'expired');
    appealFor($late)->assertStatus(409)->assertJsonPath('error.message', 'The days to appeal this decision are over.');
    appealFor($legal, null)->assertJsonPath('data.closed_because', 'rule');
    appealFor($approved, null)->assertJsonPath('data.closed_because', 'none');

    $someoneElses = decidedAd(User::factory()->create());
    appealFor($someoneElses, null)->assertNotFound();
    appealFor($someoneElses)->assertNotFound();
});

it('lets a different moderator uphold an appeal, with the answer the seller reads', function (): void {
    $decider = staffMember(StaffRole::Moderator);
    $other = staffMember(StaffRole::Moderator);
    $ad = decidedAd($this->me, staffId: $decider->id);
    appealFor($ad)->assertOk();
    $appeal = Appeal::query()->sole();

    expect(fn () => app(Appeals::class)->uphold($appeal->id, $decider->id, 'The shoes are copies of the brand.'))
        ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('appeal_own_decision'));

    app(Appeals::class)->uphold($appeal->id, $other->id, 'The logo and the price show these are copies.');

    appealFor($ad, null)->assertJsonPath('data.appeal.status', 'upheld')
        ->assertJsonPath('data.appeal.outcome_note', 'The logo and the price show these are copies.');
    expect($ad->refresh()->status)->toBe(ListingStatus::Removed)
        ->and($appeal->refresh()->reviewed_by)->toBe($other->id)
        ->and(AuditEntry::query()->where('action', 'trust.appeal.upheld')->where('actor_id', $other->id)->exists())->toBeTrue()
        ->and(fn () => app(Appeals::class)->uphold($appeal->id, $other->id, 'Deciding a second time.'))
        ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('appeal_decided'));
});

it('puts the ad live when an appeal of a return is overturned', function (): void {
    $ad = decidedAd($this->me, 'return', 'C04');
    appealFor($ad)->assertOk();

    app(Appeals::class)->overturn(Appeal::query()->sole()->id, staffMember(StaffRole::Moderator)->id, 'The number in photo 3 is the car plate, which is allowed.');

    $ad->refresh();
    expect($ad->status)->toBe(ListingStatus::Live)
        ->and($ad->expires_at)->not->toBeNull()
        ->and($ad->statusHistory->last()->note)->toBe('The number in photo 3 is the car plate, which is allowed.')
        ->and(AuditEntry::query()->where('action', 'listings.listing.reinstated')->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'trust.appeal.overturned')->exists())->toBeTrue();
    appealFor($ad, null)->assertJsonPath('data.appeal.status', 'overturned');
});

it('withdraws an appeal when the seller fixes the ad before a decision', function (): void {
    $ad = decidedAd($this->me, 'return', 'C04');
    appealFor($ad)->assertOk();

    app(ListingStateMachine::class)->submit($ad->refresh(), $this->me->id);

    $appeal = Appeal::query()->sole();
    expect($appeal->status->value)->toBe('withdrawn')
        ->and(fn () => app(Appeals::class)->overturn($appeal->id, staffMember(StaffRole::Moderator)->id, 'The photo was fine after all.'))
        ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('appeal_decided'));
});

it('withdraws an appeal when the seller deletes the ad', function (): void {
    $ad = decidedAd($this->me);
    appealFor($ad)->assertOk();

    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/me/listings/{$ad->public_id}")->assertNoContent();

    expect(Appeal::query()->sole()->status->value)->toBe('withdrawn')
        ->and(Listing::withTrashed()->find($ad->id)?->status)->toBe(ListingStatus::Removed);
});
