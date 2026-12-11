<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditEntry;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The moderation queue and console (K-2-19, K-2-20, first part): ads waiting for review, oldest
 * first; one ad as buyers will see it with its seller's history; approve, return with a rule the
 * seller can fix, or remove with a rule, then the next ad. No edit controls (BR6).
 */
function waitingAd(string $title, ?User $seller = null): Listing
{
    $seller ??= User::factory()->create();
    $ad = Listing::factory()->create(['user_id' => $seller->id, 'title' => $title]);

    return app(ListingStateMachine::class)->submit($ad, $seller->id);
}

beforeEach(function (): void {
    $this->older = waitingAd('Toyota Axio 2017');
    $this->travel(10)->minutes();
    $this->newer = waitingAd('Honda Vezel 2016');
    $this->travel(5)->minutes();
});

it('lists ads waiting for review, the longest waiting first', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));

    $this->get('/staff/moderation')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Index')
        ->where('waiting', 2)
        ->where('ads.rows.0.title', 'Toyota Axio 2017')
        ->where('ads.rows.0.category', 'Vehicles › Cars')
        ->where('ads.rows.0.price', 'Rs. 4,850,000')
        ->where('ads.rows.0.waited', '15 min')
        ->where('ads.rows.1.title', 'Honda Vezel 2016')
        ->where('next', "/staff/moderation/{$this->older->public_id}"));
});

it('shows an ad as buyers will see it, with its seller and the rules each decision may name', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->older->update(['private_values' => ['chassis_no' => 'NZE161-1234567']]);

    $this->get("/staff/moderation/{$this->older->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Review')
        ->where('ad.title', 'Toyota Axio 2017')
        ->where('ad.category', ['Vehicles', 'Cars'])
        ->where('ad.facts.0', ['field' => 'Brand', 'label' => 'Toyota'])
        ->where('ad.seller.kind', 'private')
        ->where('ad.seller.ads', ['pending_review' => 1])
        ->where('ad.history.0.status', 'pending_review')
        ->where('can_decide', true)
        ->where('urls.next', "/staff/moderation/{$this->newer->public_id}")
        ->where('rules.return', fn ($rules) => collect($rules)->pluck('code')->contains('C04') && ! collect($rules)->pluck('code')->contains('P01'))
        ->where('rules.remove', fn ($rules) => collect($rules)->pluck('code')->contains('P01') && collect($rules)->pluck('code')->contains('A01') && ! collect($rules)->pluck('code')->contains('C04'))
        // The chassis number is a private field: never on the console.
        ->where('ad', fn ($ad) => ! str_contains((string) json_encode($ad), 'NZE161')));
});

it('approves an ad, writes the audit log, and opens the next one', function (): void {
    $moderator = signInAsStaff(staffMember(StaffRole::Moderator));

    $this->post("/staff/moderation/{$this->older->public_id}/approve")
        ->assertRedirect("/staff/moderation/{$this->newer->public_id}");
    expect(flashedOn("/staff/moderation/{$this->newer->public_id}"))->toBe(['tone' => 'success', 'message' => 'Approved: Toyota Axio 2017']);

    expect($this->older->refresh()->status)->toBe(ListingStatus::Live)
        ->and($this->older->expires_at)->not->toBeNull()
        ->and(AuditEntry::query()->where('action', 'listings.listing.approved')->where('actor_id', $moderator->id)->exists())->toBeTrue();
});

it('returns an ad with a rule the seller can fix and a note, and refuses a rule that does not fit', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $url = "/staff/moderation/{$this->older->public_id}";

    $this->post("{$url}/return", ['rule_code' => 'P01', 'reason' => 'This is an imitation firearm.'])->assertRedirect();
    expect(staffErrorsOn($url)['rule_code'] ?? '')->toContain('Rule P01 is for ads that cannot be published');

    $this->post("{$url}/return", ['rule_code' => 'C05', 'reason' => 'short'])->assertRedirect();
    expect(staffErrorsOn($url))->toHaveKey('reason');

    $this->post("{$url}/return", ['rule_code' => 'c05', 'reason' => 'Photo 3 shows a phone number; take it out.'])
        ->assertRedirect("/staff/moderation/{$this->newer->public_id}");
    $change = $this->older->refresh()->statusHistory->last();
    expect($this->older->status)->toBe(ListingStatus::Returned)
        ->and($change->rule_code)->toBe('C05')
        ->and($change->note)->toBe('Photo 3 shows a phone number; take it out.');
});

it('removes an ad with a rule, and goes back to the queue when none is left', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    app(ListingStateMachine::class)->move($this->newer, ListingStatus::Live, Actor::system());

    $this->post("/staff/moderation/{$this->older->public_id}/remove", ['rule_code' => 'P01', 'reason' => 'An imitation firearm, which the rules do not allow.'])
        ->assertRedirect('/staff/moderation');
    expect(flashedOn('/staff/moderation')['message'] ?? null)->toBe('Removed: Toyota Axio 2017');
    expect($this->older->refresh()->status)->toBe(ListingStatus::Removed);
});

it('does not decide an ad twice', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    // Two moderators open the same ad; the first approves it.
    $this->post("/staff/moderation/{$this->older->public_id}/approve");

    $this->post("/staff/moderation/{$this->older->public_id}/approve")->assertRedirect("/staff/moderation/{$this->older->public_id}");
    expect(flashedOn("/staff/moderation/{$this->older->public_id}"))->toBe(['tone' => 'error', 'message' => 'Another moderator decided this ad first. Nothing was changed.'])
        ->and($this->older->refresh()->statusHistory)->toHaveCount(2);
    $this->get("/staff/moderation/{$this->older->public_id}")->assertInertia(fn (Page $page) => $page->where('can_decide', false));
});

it('lets support see the queue but not decide', function (): void {
    signInAsStaff(staffMember(StaffRole::Support));

    $this->get('/staff/moderation')->assertOk();
    $this->get("/staff/moderation/{$this->older->public_id}")->assertInertia(fn (Page $page) => $page->where('can_decide', false));
    $this->post("/staff/moderation/{$this->older->public_id}/approve")->assertForbidden();
    expect($this->older->refresh()->status)->toBe(ListingStatus::PendingReview);
});

it('keeps the queue from staff who may not see ads', function (): void {
    signInAsStaff(staffMember(StaffRole::ContentManager));

    $this->get('/staff/moderation')->assertForbidden();
    $this->get("/staff/moderation/{$this->older->public_id}")->assertForbidden();
});
