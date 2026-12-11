<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\DecisionCheck;
use App\Modules\Trust\Models\ModerationDecision;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The appeals and second-look screens (K-2-19), and the internal note on the console. Each decision
 * is checked by someone other than whoever made it; the screens say so instead of offering it.
 */
beforeEach(function (): void {
    $this->decider = staffMember(StaffRole::Moderator);
    $this->decider->update(['name' => 'Nimali Perera']);
    $this->ad = sentForReview(User::factory()->create(), ['title' => 'Copy watch']);
    app(Moderation::class)->remove($this->ad->public_id, $this->decider->id, 'P06', 'Copies of branded goods are not allowed.', 'Same seller posted copies last week.');
    $decision = ModerationDecision::query()->sole();
    $this->appeal = Appeal::query()->create([
        'decision_id' => $decision->id, 'listing_id' => $this->ad->id, 'user_id' => $this->ad->user_id, 'original_staff_id' => $this->decider->id,
        'text' => 'The watch is original; the receipt is in photo 2.', 'status' => 'open', 'created_at' => now(),
    ]);
});

it('lists the appeals waiting, and shows one with the decision it is about', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));

    $this->get('/staff/moderation/appeals')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Appeals')
        ->where('appeals.total', 1)
        ->where('appeals.rows.0.title', 'Copy watch')
        ->where('appeals.rows.0.rule_code', 'P06')
        ->where('appeals.rows.0.decided_by', 'Nimali Perera'));

    $this->get("/staff/moderation/appeals/{$this->appeal->id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Appeal')
        ->where('appeal.text', 'The watch is original; the receipt is in photo 2.')
        ->where('appeal.decision.outcome', 'remove')
        ->where('appeal.decision.rule_title', 'Fake branded goods')
        ->where('appeal.decision.internal_note', 'Same seller posted copies last week.')
        ->where('appeal.decision.by', 'Nimali Perera')
        ->where('own_decision', false)
        ->where('can_decide', true)
        ->where('urls.ad', "/staff/moderation/{$this->ad->public_id}"));
});

it('offers the ready notes for upholding an appeal, in the seller\'s language', function (): void {
    User::query()->whereKey($this->ad->user_id)->update(['locale' => 'ta']);
    signInAsStaff(staffMember(StaffRole::Moderator));

    $this->get("/staff/moderation/appeals/{$this->appeal->id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('seller_locale', 'ta')
        ->where('replies', fn ($replies) => count($replies) === 17 && collect($replies)->contains(fn (array $reply): bool => $reply['rule_code'] === null && $reply['text']['ta'] !== '')));
});

it('does not let the moderator who decided decide the appeal', function (): void {
    signInAsStaff($this->decider);

    $this->get("/staff/moderation/appeals/{$this->appeal->id}")->assertInertia(fn (Page $page) => $page
        ->where('own_decision', true)
        ->where('can_decide', false));
    $this->post("/staff/moderation/appeals/{$this->appeal->id}/overturn", ['note' => 'I was wrong about the watch.'])
        ->assertRedirect("/staff/moderation/appeals/{$this->appeal->id}");
    expect(flashedOn("/staff/moderation/appeals/{$this->appeal->id}"))->toBe(['tone' => 'error', 'message' => 'You made this decision, so another moderator must decide the appeal.'])
        ->and($this->appeal->refresh()->status->value)->toBe('open');
});

it('overturns an appeal from the screen, and asks for a sentence for the seller', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $url = "/staff/moderation/appeals/{$this->appeal->id}";

    $this->post("{$url}/overturn", ['note' => 'short'])->assertRedirect();
    expect(staffErrorsOn($url))->toHaveKey('note');

    $this->post("{$url}/overturn", ['note' => 'The receipt in photo 2 shows the watch is original.'])->assertRedirect('/staff/moderation/appeals');
    expect(flashedOn('/staff/moderation/appeals')['message'] ?? null)->toBe('Appeal overturned, the ad is live: Copy watch')
        ->and($this->ad->refresh()->status)->toBe(ListingStatus::Live);
});

it('lets support see appeals and second looks but not decide them', function (): void {
    signInAsStaff(staffMember(StaffRole::Support));

    $this->get("/staff/moderation/appeals/{$this->appeal->id}")->assertOk()->assertInertia(fn (Page $page) => $page->where('can_decide', false));
    $this->post("/staff/moderation/appeals/{$this->appeal->id}/uphold", ['note' => 'The watch is a copy.'])->assertForbidden();
    $this->get('/staff/moderation/checks')->assertOk();
});

it('lists second looks by kind and confirms one from the screen', function (): void {
    $severe = sentForReview(User::factory()->create(), ['title' => 'Air gun']);
    app(Moderation::class)->remove($severe->public_id, $this->decider->id, 'P01', 'Air guns are not allowed on Marketeka.');
    $check = DecisionCheck::query()->sole();
    signInAsStaff(staffMember(StaffRole::Moderator));

    $this->get('/staff/moderation/checks?filter[kind]=second_review')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Checks')
        ->where('checks.total', 1)
        ->where('checks.rows.0.title', 'Air gun')
        ->where('kinds', ['second_review', 'sample']));
    $this->get('/staff/moderation/checks?filter[kind]=sample')->assertInertia(fn (Page $page) => $page->where('checks.total', 0));

    $this->get("/staff/moderation/checks/{$check->id}")->assertInertia(fn (Page $page) => $page
        ->component('moderation/Check')
        ->where('check.kind', 'second_review')
        ->where('check.listing_status', 'removed')
        ->where('can_decide', true));
    $this->post("/staff/moderation/checks/{$check->id}/confirm")->assertRedirect('/staff/moderation/checks');
    expect($check->refresh()->status->value)->toBe('confirmed');
});

it('keeps the internal note a moderator writes on the console, and only for staff', function (): void {
    $ad = sentForReview(establishedSeller(), ['title' => 'Honda Vezel 2016']);
    signInAsStaff(staffMember(StaffRole::Moderator));

    $this->post("/staff/moderation/{$ad->public_id}/approve", ['internal_note' => str_repeat('x', 1001)])->assertRedirect();
    expect(staffErrorsOn("/staff/moderation/{$ad->public_id}"))->toHaveKey('internal_note');

    $this->post("/staff/moderation/{$ad->public_id}/approve", ['internal_note' => 'Called the dealer: the car is in their yard.'])->assertRedirect();
    expect(ModerationDecision::query()->where('listing_id', $ad->id)->sole()->internal_note)->toBe('Called the dealer: the car is in their yard.');

    // The queue page counts the other queues: the appeal made in beforeEach, no second look.
    $this->get('/staff/moderation')->assertInertia(fn (Page $page) => $page->where('other.appeals.count', 1)->where('other.checks.count', 0));
});
