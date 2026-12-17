<?php

declare(strict_types=1);

use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\VerificationDocument;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Identity\Models\UserVerification;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;
use App\Modules\Trust\Actions\TrustPersonalData;
use App\Modules\Trust\Models\Review;
use App\Shared\Audit\AuditEntry;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;

/**
 * Reviews of sellers (K-5-09, TRS-06; BR12): only after a real contact about the ad, a day to 90
 * days after it, once per ad, never of oneself or one's own team. Some are held for a person; the
 * seller answers; members report; staff publish, keep or hide under a review rule, never editing.
 */
function reviewAs(?User $member): void
{
    // The members' guard again: a back-office request earlier in the test made the staff one the default.
    app('auth')->forgetGuards();
    app('auth')->shouldUse('web');
    if ($member !== null) {
        test()->actingAs($member, 'web');
    }
}

function reviewAd(User $seller, array $state = []): Listing
{
    return Listing::factory()->create([
        'user_id' => $seller->id, 'title' => 'Toyota Axio 2017', 'status' => ListingStatus::Live,
        'contact_phone_ids' => [UserPhone::query()->where('user_id', $seller->id)->value('id')],
        'published_at' => now(), 'expires_at' => now()->addDays(60), ...$state,
    ]);
}

/** The buyer asks about the ad and the seller answers: a real contact. */
function reviewDealing(User $buyer, User $seller, Listing $ad): void
{
    reviewAs($buyer);
    $chat = startChat($ad, 'Is it still available?')->assertCreated()->json('data.id');
    reviewAs($seller);
    chatSend($chat, 'Yes, come and see it.')->assertCreated();
}

function reviewWrite(Listing $ad, int $rating, array $tags = [], ?string $body = null): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/reviews', ['ad' => $ad->public_id, 'rating' => $rating, 'tags' => $tags, 'body' => $body]);
}

function reviewCheck(Listing $ad): TestResponse
{
    return test()->withHeaders(fromWebsite())->getJson("/api/v1/me/reviews/check?ad={$ad->public_id}");
}

beforeEach(function (): void {
    config(['features.reviews.default' => true]);
    $this->seller = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Chathura P.', 'created_at' => now()->subYear()]);
    $this->buyer = User::factory()->withPhone('+94770000001')->create(['display_name' => 'Nimal', 'created_at' => now()->subYear()]);
    $this->ad = reviewAd($this->seller);
});

it('lets a member review a seller only after a real contact, a day to 90 days after it, once', function (): void {
    reviewAs($this->buyer);
    reviewCheck($this->ad)->assertForbidden()->assertJsonPath('error.code', 'review_no_contact');

    reviewDealing($this->buyer, $this->seller, $this->ad);
    reviewAs($this->buyer);
    reviewCheck($this->ad)->assertUnprocessable()->assertJsonPath('error.code', 'review_too_soon');
    test()->getJson('/api/v1/me/reviews')->assertOk()->assertJsonPath('data.can_review', []);

    $this->travel(2)->days();
    reviewAs($this->buyer);
    reviewCheck($this->ad)->assertOk()
        ->assertJsonPath('data.ad', ['id' => $this->ad->public_id, 'title' => 'Toyota Axio 2017'])
        ->assertJsonPath('data.seller.name', 'Chathura P.')
        ->assertJsonPath('data.tags.0', ['key' => 'as_described', 'label' => 'As described'])
        ->assertJsonPath('data.tags_max', 4);
    test()->getJson('/api/v1/me/reviews')->assertOk()
        ->assertJsonPath('data.can_review.0.ad.id', $this->ad->public_id)
        ->assertJsonPath('data.can_review.0.via', 'chat');

    reviewWrite($this->ad, 5, ['as_described', 'quick_reply'], 'Car was exactly as shown. Smooth deal.')->assertCreated()
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.rating', 5)
        ->assertJsonPath('data.text_lang', 'en')
        ->assertJsonPath('data.tags.1', ['key' => 'quick_reply', 'label' => 'Quick to reply']);
    reviewWrite($this->ad, 4)->assertConflict()->assertJsonPath('error.code', 'review_exists');
    test()->getJson('/api/v1/me/reviews')->assertOk()->assertJsonPath('data.can_review', [])->assertJsonPath('data.written.0.status', 'published');

    // The seller hears of it, with the ad and the stars, never who wrote it.
    $notice = MemberNotification::query()->where('user_id', $this->seller->id)->where('type', NoticeType::ReviewReceived)->sole();
    expect($notice->data)->toMatchArray(['title' => 'Toyota Axio 2017', 'count' => 5, 'listing' => $this->ad->public_id]);

    $this->travel(100)->days();
    $other = reviewAd($this->seller, ['title' => 'Honda Fit 2014']);
    reviewDealing($this->buyer, $this->seller, $other);
    $this->travel(91)->days();
    reviewAs($this->buyer);
    reviewCheck($other)->assertUnprocessable()->assertJsonPath('error.code', 'review_too_late');
});

it('counts a number shown to a signed-in member as a contact', function (): void {
    reviewAs($this->buyer);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/ads/{$this->ad->public_id}/contact", ['kind' => 'phone'])->assertOk();
    $this->travel(2)->days();
    reviewAs($this->buyer);
    reviewCheck($this->ad)->assertOk();
    reviewWrite($this->ad, 3)->assertCreated();
    expect(Review::query()->sole()->evidence_kind)->toBe('reveal');
});

it('refuses reviews of one\'s own ad or one\'s own team, and words with contact details or unknown tags', function (): void {
    reviewAs($this->seller);
    reviewCheck($this->ad)->assertForbidden()->assertJsonPath('error.code', 'review_own_ad');

    // A teammate of the seller's business.
    $business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id, 'owner_user_id' => $this->seller->id, 'name' => 'Lanka Motors',
        'slug' => 'lanka-motors', 'type' => BusinessType::Company, 'registration_no' => 'PV/77', 'verification_status' => 'verified',
        'verified_at' => now(), 'status' => 'active',
    ]);
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $this->seller->id, 'role' => BusinessMember::OWNER, 'created_at' => now()]);
    UserVerification::query()->create([
        'user_id' => $this->seller->id, 'type' => UserVerification::BUSINESS, 'business_id' => $business->id, 'subject_name' => 'Lanka Motors',
        'document_type' => VerificationDocument::cases()[0], 'documents' => [], 'status' => VerificationStatus::Approved,
    ]);
    $agent = User::factory()->withPhone('+94770000002')->create(['created_at' => now()->subYear()]);
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $agent->id, 'role' => 'agent', 'invited_by' => $this->seller->id, 'created_at' => now()]);
    app(Affiliations::class)->join($agent->id, $business->id);
    reviewAs($agent);
    reviewCheck($this->ad)->assertForbidden()->assertJsonPath('error.code', 'review_own_team');

    reviewDealing($this->buyer, $this->seller, $this->ad);
    $this->travel(2)->days();
    reviewAs($this->buyer);
    reviewWrite($this->ad, 1, [], 'Call me on 0771234567 for the truth')->assertUnprocessable()->assertJsonValidationErrors(['body'], 'error.fields');
    reviewWrite($this->ad, 1, ['not_a_tag'])->assertUnprocessable()->assertJsonValidationErrors(['tags'], 'error.fields');
    reviewWrite($this->ad, 6)->assertUnprocessable()->assertJsonValidationErrors(['rating'], 'error.fields');
    expect(Review::query()->count())->toBe(0);
});

it('holds a new member\'s review, and a second one of the same seller, for a person', function (): void {
    $newcomer = User::factory()->withPhone('+94770000003')->create(['created_at' => now()]);
    reviewDealing($newcomer, $this->seller, $this->ad);
    $this->travel(2)->days();
    reviewAs($newcomer);
    reviewWrite($this->ad, 1, [], 'Never turned up.')->assertCreated()->assertJsonPath('data.status', 'held');
    expect(Review::query()->sole()->hold_reason)->toBe('new_account')
        ->and(MemberNotification::query()->where('type', NoticeType::ReviewReceived)->count())->toBe(0);

    reviewDealing($this->buyer, $this->seller, $this->ad);
    $second = reviewAd($this->seller, ['title' => 'Honda Fit 2014']);
    reviewDealing($this->buyer, $this->seller, $second);
    $this->travel(2)->days();
    reviewAs($this->buyer);
    reviewWrite($this->ad, 5)->assertCreated()->assertJsonPath('data.status', 'published');
    reviewWrite($second, 5)->assertCreated()->assertJsonPath('data.status', 'held');
    expect(Review::query()->where('listing_id', $second->id)->value('hold_reason'))->toBe('same_seller');

    // Held reviews are not on the seller's profile.
    reviewAs(null);
    test()->getJson("/api/v1/sellers/{$this->seller->public_id}/reviews")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.summary.count', 1);
});

it('shows a seller\'s published reviews with the average from three, and the rating on their ad, profile and shop', function (): void {
    $ratings = [5, 4, 4];
    foreach ($ratings as $i => $rating) {
        $buyer = User::factory()->withPhone('+9477000010'.$i)->create(['display_name' => "Buyer {$i}", 'created_at' => now()->subYear()]);
        $ad = reviewAd($this->seller, ['title' => "Ad {$i}"]);
        reviewDealing($buyer, $this->seller, $ad);
        $this->travel(2)->days();
        reviewAs($buyer);
        reviewWrite($ad, $rating, [], $i === 0 ? 'කාර් එක හොඳයි' : null)->assertCreated()->assertJsonPath('data.status', 'published');
        if ($i === 1) {
            reviewAs(null);
            test()->getJson("/api/v1/ads/{$this->ad->public_id}")->assertOk()->assertJsonPath('data.seller.rating', ['count' => 2, 'average' => null]);
        }
    }

    reviewAs(null);
    test()->getJson("/api/v1/sellers/{$this->seller->public_id}/reviews")->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.summary', ['count' => 3, 'average' => 4.3])
        ->assertJsonPath('meta.stars', [['rating' => 5, 'reviews' => 1], ['rating' => 4, 'reviews' => 2], ['rating' => 3, 'reviews' => 0], ['rating' => 2, 'reviews' => 0], ['rating' => 1, 'reviews' => 0]])
        ->assertJsonPath('meta.min_shown', 3)
        ->assertJsonPath('data.2.body', 'කාර් එක හොඳයි')
        ->assertJsonPath('data.2.text_lang', 'si')
        ->assertJsonPath('data.2.reviewer.name', 'Buyer 0')
        ->assertJsonPath('data.2.ad.title', 'Ad 0');
    test()->getJson("/api/v1/ads/{$this->ad->public_id}")->assertOk()->assertJsonPath('data.seller.rating', ['count' => 3, 'average' => 4.3]);
    test()->getJson("/api/v1/sellers/{$this->seller->public_id}")->assertOk()->assertJsonPath('data.rating', ['count' => 3, 'average' => 4.3]);

    // Off: no rating anywhere, and no reviews to read.
    config(['features.reviews.default' => false]);
    test()->getJson("/api/v1/ads/{$this->ad->public_id}")->assertOk()->assertJsonPath('data.seller.rating', null);
    test()->getJson("/api/v1/sellers/{$this->seller->public_id}")->assertOk()->assertJsonPath('data.rating', null);
    test()->getJson("/api/v1/sellers/{$this->seller->public_id}/reviews")->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('lets the seller answer a published review, without contact details, and the writer delete theirs', function (): void {
    reviewDealing($this->buyer, $this->seller, $this->ad);
    $this->travel(2)->days();
    reviewAs($this->buyer);
    $id = reviewWrite($this->ad, 2, ['slow_reply'])->assertCreated()->json('data.id');

    reviewAs($this->seller);
    test()->getJson('/api/v1/me/reviews/received')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.reply_max', 600);
    test()->withHeaders(fromWebsite())->putJson("/api/v1/me/reviews/{$id}/reply", ['reply' => 'See www.example.com'])->assertUnprocessable()->assertJsonValidationErrors(['reply'], 'error.fields');
    test()->withHeaders(fromWebsite())->putJson("/api/v1/me/reviews/{$id}/reply", ['reply' => 'Sorry, I was travelling that week.'])->assertOk()
        ->assertJsonPath('data.reply.body', 'Sorry, I was travelling that week.')
        ->assertJsonPath('data.reply.text_lang', 'en');

    // Only the seller of that ad may answer.
    reviewAs($this->buyer);
    test()->withHeaders(fromWebsite())->putJson("/api/v1/me/reviews/{$id}/reply", ['reply' => 'Hi'])->assertNotFound();

    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/me/reviews/{$id}")->assertNoContent();
    expect(Review::query()->count())->toBe(0);
});

it('sends reported reviews to staff, who keep them or hide them under a review rule, audited', function (): void {
    reviewDealing($this->buyer, $this->seller, $this->ad);
    $this->travel(2)->days();
    reviewAs($this->buyer);
    $id = reviewWrite($this->ad, 1, [], 'Rude seller.')->assertCreated()->json('data.id');

    reviewAs($this->seller);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/reviews/{$id}/report")->assertNoContent();
    test()->withHeaders(fromWebsite())->postJson("/api/v1/reviews/{$id}/report")->assertNoContent();
    expect(Review::query()->sole())->report_count->toBe(1)->reported_at->not->toBeNull();

    reviewAs(null);
    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/moderation/reviews')->assertForbidden();

    $moderator = signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/moderation/reviews?queue=reported')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Reviews')
        ->where('queue', 'reported')
        ->where('counts', ['held' => 0, 'reported' => 1, 'hidden' => 0])
        ->where('reviews.rows.0.id', $id)
        ->where('reviews.rows.0.body', 'Rude seller.')
        ->where('reviews.rows.0.rating', 1)
        ->where('reviews.rows.0.reports', 1)
        ->where('reviews.rows.0.evidence', 'chat')
        ->where('reviews.rows.0.seller.name', 'Chathura P.')
        ->where('reviews.rows.0.reviewer.name', 'Nimal')
        ->where('reviews.rows.0.ad.url', "/staff/moderation/{$this->ad->public_id}")
        ->where('rules', fn ($rules) => collect($rules)->pluck('code')->all() === ['R01', 'R02', 'R03', 'R04']));

    $this->post("/staff/moderation/reviews/{$id}/keep")->assertRedirect();
    expect(flashedOn('/staff/moderation/reviews'))->toBe(['tone' => 'success', 'message' => 'The review stays up; its reports are cleared.']);
    expect(Review::query()->sole())->status->toBe('published')->reported_at->toBeNull()
        ->and(AuditEntry::query()->where('action', 'trust.review.kept')->where('actor_id', $moderator->id)->count())->toBe(1);

    // Hiding needs a review rule and a reason.
    $queue = '/staff/moderation/reviews?queue=reported';
    $this->post("/staff/moderation/reviews/{$id}/hide", ['rule_code' => 'P01', 'reason' => 'Insults the seller by name.'])->assertRedirect();
    expect(staffErrorsOn($queue))->toHaveKey('rule_code');
    $this->post("/staff/moderation/reviews/{$id}/hide", ['rule_code' => 'R02', 'reason' => ''])->assertRedirect();
    expect(staffErrorsOn($queue))->toHaveKey('reason');
    $this->post("/staff/moderation/reviews/{$id}/hide", ['rule_code' => 'R02', 'reason' => 'Insults the seller by name.'])->assertRedirect();
    expect(Review::query()->sole())->status->toBe('hidden')->rule_code->toBe('R02')->body->toBe('Rude seller.')->rating->toBe(1);
    $entry = AuditEntry::query()->where('action', 'trust.review.hidden')->sole();
    expect($entry->reason)->toBe('Insults the seller by name.');

    // The writer sees it was hidden, and under which rule.
    reviewAs($this->buyer);
    test()->getJson('/api/v1/me/reviews')->assertOk()->assertJsonPath('data.written.0.status', 'hidden')->assertJsonPath('data.written.0.rule.code', 'R02');
    reviewAs(null);
    test()->getJson("/api/v1/sellers/{$this->seller->public_id}/reviews")->assertOk()->assertJsonCount(0, 'data');
});

it('lets staff publish a held review, which tells the seller', function (): void {
    $newcomer = User::factory()->withPhone('+94770000003')->create(['created_at' => now()]);
    reviewDealing($newcomer, $this->seller, $this->ad);
    $this->travel(2)->days();
    reviewAs($newcomer);
    $id = reviewWrite($this->ad, 4)->assertCreated()->json('data.id');

    reviewAs(null);
    $moderator = signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/moderation/reviews')->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('queue', 'held')
        ->where('reviews.rows.0.id', $id)
        ->where('reviews.rows.0.hold', 'The writer joined recently'));
    $this->post("/staff/moderation/reviews/{$id}/publish")->assertRedirect();
    $this->post("/staff/moderation/reviews/{$id}/publish")->assertRedirect();

    expect(Review::query()->sole()->status)->toBe('published')
        ->and(AuditEntry::query()->where('action', 'trust.review.published')->where('actor_id', $moderator->id)->count())->toBe(1)
        ->and(MemberNotification::query()->where('user_id', $this->seller->id)->where('type', NoticeType::ReviewReceived)->count())->toBe(1);
});

it('gives members their reviews in their data copy, and forgets the writer when their account is erased', function (): void {
    reviewDealing($this->buyer, $this->seller, $this->ad);
    $this->travel(2)->days();
    reviewAs($this->buyer);
    reviewWrite($this->ad, 5, ['friendly'], 'Lovely seller.')->assertCreated();

    $data = app(TrustPersonalData::class);
    expect($data->export($this->buyer->id)['reviews_you_wrote'][0])->toMatchArray(['ad' => $this->ad->public_id, 'rating' => 5, 'tags' => ['friendly'], 'words' => 'Lovely seller.'])
        ->and($data->export($this->seller->id)['reviews_of_your_ads'][0])->toMatchArray(['ad' => $this->ad->public_id, 'rating' => 5, 'your_answer' => null])
        ->and($data->export($this->seller->id)['reviews_of_your_ads'][0])->not->toHaveKey('reviewer');

    expect($data->erase($this->buyer->id))->toBe(1)
        ->and(Review::query()->sole()->reviewer_id)->toBeNull();
    reviewAs(null);
    test()->getJson("/api/v1/sellers/{$this->seller->public_id}/reviews")->assertOk()->assertJsonPath('data.0.reviewer.name', null);

    expect($data->erase($this->seller->id))->toBe(1)
        ->and(Review::query()->count())->toBe(0);
});
