<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Models\Listing;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The moderation queues (K-2-17, MODERATION.md §2): ads the risk rules held first, then first ads
 * of new sellers, then the rest, each the longest waiting first; and beside each ad, what the
 * rules found and the published rule it points to.
 */
beforeEach(function (): void {
    $this->standard = sentForReview(establishedSeller(), ['title' => 'Honda Vezel 2016']);
    $this->travel(5)->minutes();
    $this->newSeller = sentForReview(User::factory()->create(), ['title' => 'Nissan Leaf 2018']);
    $this->travel(5)->minutes();
    $this->held = sentForReview(establishedSeller(), ['title' => 'Suzuki Alto 2015', 'description' => 'Comes with an air rifle.']);
    $this->travel(5)->minutes();
    signInAsStaff(staffMember(StaffRole::Moderator));
});

it('works high-risk ads first, then new sellers, then the rest', function (): void {
    $this->get('/staff/moderation')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Index')
        ->where('ads.rows.0.title', 'Suzuki Alto 2015')
        ->where('ads.rows.0.review_queue', 'high_risk')
        ->where('ads.rows.0.risk_score', 50)
        ->where('ads.rows.1.title', 'Nissan Leaf 2018')
        ->where('ads.rows.1.review_queue', 'new_seller')
        ->where('ads.rows.2.title', 'Honda Vezel 2016')
        ->where('ads.rows.2.review_queue', 'standard')
        ->where('queues', ['high_risk', 'new_seller', 'standard'])
        ->where('next', "/staff/moderation/{$this->held->public_id}"));

    // Sorted by time instead, the longest waiting comes first whatever its queue.
    $this->get('/staff/moderation?sort=submitted_at')->assertInertia(fn (Page $page) => $page
        ->where('ads.rows.0.title', 'Honda Vezel 2016'));
});

it('shows one queue at a time', function (): void {
    $this->get('/staff/moderation?filter[queue]=new_seller')->assertInertia(fn (Page $page) => $page
        ->where('ads.total', 1)
        ->where('ads.rows.0.title', 'Nissan Leaf 2018'));
});

it('shows the moderator what the risk rules found, with the rule each points to', function (): void {
    $this->get("/staff/moderation/{$this->held->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Review')
        ->where('ad.review_queue', 'high_risk')
        ->where('risk.checked', true)
        ->where('risk.signals.0', [
            'rule' => 'screening_term',
            'text' => 'The description contains “air rifle”, a screening term.',
            'code' => 'P01',
            'code_title' => 'Weapons and explosives',
            'links' => [],
        ])
        // The sequential id stays on the server (12).
        ->missing('ad.listing_id'));

    $this->get("/staff/moderation/{$this->newSeller->public_id}")->assertInertia(fn (Page $page) => $page
        ->where('risk.signals', [['rule' => 'new_seller', 'text' => 'A new account (days since it was opened: 0).', 'code' => null, 'code_title' => null, 'links' => []]]));

    $this->get("/staff/moderation/{$this->standard->public_id}")->assertInertia(fn (Page $page) => $page
        ->where('risk.checked', true)
        ->where('risk.signals', []));
});

it('shows where else an ad\'s photos are, with the other ads to open beside it (K-7-07)', function (): void {
    $scam = sentWithPhotos(establishedSeller(), ['a5a5a5a5a5a5a5a5'], ['title' => 'Toyota Aqua 2015 pay advance']);
    app(ListingStateMachine::class)->remove($scam->public_id, staffMember(StaffRole::Moderator)->id, 'F03', 'Uses another seller\'s photos and name.');
    $other = sentWithPhotos(establishedSeller(), ['a5a5a5a5a5a5a5a5'], ['title' => 'Toyota Aqua 2015']);
    $copy = sentWithPhotos(establishedSeller(), ['a5a5a5a5a5a5a5a2'], ['title' => 'Aqua 2015 quick sale']);

    $this->get("/staff/moderation/{$copy->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('ad.review_queue', 'high_risk')
        ->where('risk.signals', [[
            'rule' => 'photo_reused',
            'text' => 'Photos of this ad that are also on ads of other accounts: 1 (ads: 2, accounts: 2, in the last 365 days). It can be a dealer’s stock photo, or a copied ad: open the other ads and compare. Staff removed 1 of those ads.',
            'code' => 'C04',
            'code_title' => 'Photos',
            // The removed ad first: it says the most.
            'links' => [
                ['label' => 'Other ad 1', 'url' => "/staff/moderation/{$scam->public_id}"],
                ['label' => 'Other ad 2', 'url' => "/staff/moderation/{$other->public_id}"],
            ],
        ]]));

    // The other ads open in the console, the removed one too.
    $this->get("/staff/moderation/{$scam->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page->where('ad.status', 'removed'));

    // In the staff member's language.
    signInAsStaff(staffMember(StaffRole::Moderator))->update(['locale' => 'ta']);
    $this->get("/staff/moderation/{$copy->public_id}")->assertInertia(fn (Page $page) => $page
        ->where('risk.signals.0.text', fn (string $text) => preg_match('/\p{Tamil}/u', $text) === 1 && ! str_contains($text, 'Photos of this ad'))
        ->where('risk.signals.0.links.0.label', 'மற்ற விளம்பரம் 1'));
});

it('shows the findings in the staff member\'s language, with the seller\'s words as written', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::Moderator));
    $staff->update(['locale' => 'si']);

    $this->get("/staff/moderation/{$this->held->public_id}")->assertInertia(fn (Page $page) => $page
        ->where('risk.signals.0.text', 'විස්තරය තුළ පරීක්ෂණ වචනයක් වන “air rifle” ඇත.')
        ->where('risk.signals.0.code_title', fn (string $title) => preg_match('/\p{Sinhala}/u', $title) === 1));
});

it('shows only what was found the last time an ad was sent, after the seller fixed it', function (): void {
    $machine = app(ListingStateMachine::class);
    $machine->returnToSeller($this->held->public_id, staffMember(StaffRole::Moderator)->id, 'C03', 'Take the air rifle out of the description.');
    $this->held->refresh()->update(['description' => 'One owner, full service record.']);
    $machine->submit($this->held->refresh(), $this->held->user_id);

    $this->get("/staff/moderation/{$this->held->public_id}")->assertInertia(fn (Page $page) => $page
        ->where('ad.review_queue', 'standard')
        ->where('risk.signals', []));
});

it('says when the risk rules have not read an ad yet, and works it first', function (): void {
    Listing::query()->whereKey($this->standard->id)->update(['review_queue' => null, 'risk_score' => null]);

    $this->get('/staff/moderation')->assertInertia(fn (Page $page) => $page
        // Not checked counts as high risk: the older of the two comes first.
        ->where('ads.rows.0.title', 'Honda Vezel 2016')
        ->where('ads.rows.0.review_queue', null));
    $this->get('/staff/moderation?filter[queue]=high_risk')->assertInertia(fn (Page $page) => $page
        ->where('ads.total', 2));
    $this->get("/staff/moderation/{$this->standard->public_id}")->assertInertia(fn (Page $page) => $page
        ->where('risk.checked', false));
});
