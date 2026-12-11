<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Trust\Contracts\Appeals;
use App\Modules\Trust\Contracts\DecisionChecks;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\DecisionCheck;
use App\Modules\Trust\Models\ModerationDecision;
use App\Shared\Audit\AuditEntry;
use App\Shared\Http\ApiException;
use Illuminate\Validation\ValidationException;

/**
 * The decision record and second looks (K-2-19, 11 §8, MODERATION.md §1.5, §2): every decision is
 * recorded with its queue, its time waited and what the risk rules had found; a removal under a
 * severe rule waits for a second moderator; and a share of approvals by the rules is checked by a
 * person. Nobody checks their own decision.
 */
it('records a staff decision with its queue, time waited, the risk findings and an internal note', function (): void {
    // The clock stands still but for the 7 minutes below: a second ticking by while the ad is
    // sent would otherwise make the wait 421 seconds.
    $this->freezeSecond();
    $moderator = staffMember(StaffRole::Moderator);
    $ad = sentForReview(establishedSeller(), ['description' => 'Comes with an air rifle.']);
    $this->travel(7)->minutes();

    app(Moderation::class)->approve($ad->public_id, $moderator->id, 'An air rifle box only, empty: checked the photos.');

    $decision = ModerationDecision::query()->sole();
    expect($decision->decision->value)->toBe('approve')
        ->and($decision->staff_id)->toBe($moderator->id)
        ->and($decision->queue)->toBe('high_risk')
        ->and($decision->seconds_in_queue)->toBe(420)
        ->and($decision->risk_signals)->toContain(['rule' => 'screening_term', 'rule_code' => 'P01'])
        ->and($decision->internal_note)->toBe('An air rifle box only, empty: checked the photos.')
        ->and($decision->rule_code)->toBeNull();
});

it('records an approval by the rules with no staff member, and samples a share of them', function (): void {
    config(['features.auto_approve.default' => true, 'moderation.sample_percent' => 100]);
    $sampled = sentForReview(establishedSeller());
    config(['moderation.sample_percent' => 0]);
    $notSampled = sentForReview(establishedSeller());

    $decision = ModerationDecision::query()->where('listing_id', $sampled->id)->sole();
    expect($decision->staff_id)->toBeNull()
        ->and($decision->queue)->toBe('standard')
        ->and(DecisionCheck::query()->where('listing_id', $sampled->id)->sole()->kind->value)->toBe('sample')
        ->and(ModerationDecision::query()->where('listing_id', $notSampled->id)->exists())->toBeTrue()
        ->and(DecisionCheck::query()->where('listing_id', $notSampled->id)->exists())->toBeFalse();
});

it('keeps decisions append-only, and records nothing for a decision the status machine refuses', function (): void {
    $moderator = staffMember(StaffRole::Moderator);
    $ad = sentForReview(establishedSeller());
    app(Moderation::class)->approve($ad->public_id, $moderator->id);

    expect(fn () => app(Moderation::class)->approve($ad->public_id, $moderator->id))->toThrow(ApiException::class)
        ->and(ModerationDecision::query()->count())->toBe(1)
        ->and(fn () => ModerationDecision::query()->sole()->update(['internal_note' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => ModerationDecision::query()->sole()->delete())->toThrow(LogicException::class);
});

it('sends a removal under a severe rule to a second moderator, who confirms it', function (): void {
    $decider = staffMember(StaffRole::Moderator);
    $second = staffMember(StaffRole::Moderator);
    $severe = sentForReview(establishedSeller(), ['title' => 'Air gun']);
    $major = sentForReview(establishedSeller(), ['title' => 'Copy watch']);
    app(Moderation::class)->remove($severe->public_id, $decider->id, 'P01', 'Air guns are not allowed on Marketeka.');
    app(Moderation::class)->remove($major->public_id, $decider->id, 'P06', 'Copies of branded goods are not allowed.');

    $check = DecisionCheck::query()->sole();
    expect($check->listing_id)->toBe($severe->id)
        ->and($check->kind->value)->toBe('second_review')
        ->and(fn () => app(DecisionChecks::class)->confirm($check->id, $decider->id))
        ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('check_own_decision'));

    app(DecisionChecks::class)->confirm($check->id, $second->id);

    expect($check->refresh()->status->value)->toBe('confirmed')
        ->and($check->checked_by)->toBe($second->id)
        ->and($severe->refresh()->status)->toBe(ListingStatus::Removed)
        ->and(AuditEntry::query()->where('action', 'trust.check.confirmed')->where('actor_id', $second->id)->exists())->toBeTrue();
});

it('puts the ad live when the second moderator reverses a severe removal, lifts the suspension, and closes its appeal', function (): void {
    signInMemberByCode()->assertOk();
    $me = User::query()->orderByDesc('id')->firstOrFail();
    $ad = sentForReview($me, ['title' => 'Toy gun for children']);
    app(Moderation::class)->remove($ad->public_id, staffMember(StaffRole::Moderator)->id, 'P01', 'Imitation firearms are not allowed.');

    // A severe removal suspends the account at once (K-2-21): the seller is signed out.
    expect($me->refresh()->status->value)->toBe('suspended');
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/listings/{$ad->public_id}/appeal")->assertUnauthorized();
    // An appeal that reaches the decision another way (through support; there is no screen for it yet) is closed by the reversal.
    app(Appeals::class)->send($ad->public_id, $me->id, 'It is a plastic water pistol for a five-year-old.');

    app(DecisionChecks::class)->reverse(DecisionCheck::query()->sole()->id, staffMember(StaffRole::Moderator)->id, 'A plastic water pistol, plainly a toy: allowed.');

    expect($ad->refresh()->status)->toBe(ListingStatus::Live)
        ->and($ad->held_at)->toBeNull()
        ->and($me->refresh()->status->value)->toBe('active')
        ->and(DecisionCheck::query()->sole()->status->value)->toBe('reversed')
        ->and(Appeal::query()->sole()->status->value)->toBe('withdrawn')
        ->and(AuditEntry::query()->where('action', 'trust.check.reversed')->exists())->toBeTrue();
});

it('removes a sampled ad with a rule when the check finds it should not be live, and records that removal', function (): void {
    config(['features.auto_approve.default' => true, 'moderation.sample_percent' => 100]);
    $ad = sentForReview(establishedSeller());
    $check = DecisionCheck::query()->sole();
    $checker = staffMember(StaffRole::Moderator);

    expect(fn () => app(DecisionChecks::class)->reverse($check->id, $checker->id, 'Photo 2 shows a different car.'))
        ->toThrow(ValidationException::class);

    app(DecisionChecks::class)->reverse($check->id, $checker->id, 'Photo 2 shows a different car, from another ad.', 'D01');

    expect($ad->refresh()->status)->toBe(ListingStatus::Removed)
        ->and($check->refresh()->status->value)->toBe('reversed')
        ->and(ModerationDecision::query()->where('listing_id', $ad->id)->orderByDesc('id')->first()?->decision->value)->toBe('remove');
});

it('closes a second look whose ad moved on first', function (): void {
    config(['features.auto_approve.default' => true, 'moderation.sample_percent' => 100]);
    $seller = establishedSeller();
    $ad = sentForReview($seller);

    app(ListingStateMachine::class)->markSold($ad->refresh(), $seller->id);

    expect(DecisionCheck::query()->sole()->status->value)->toBe('closed')
        ->and(fn () => app(DecisionChecks::class)->confirm(DecisionCheck::query()->sole()->id, staffMember(StaffRole::Moderator)->id))
        ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe('check_done'));
});
