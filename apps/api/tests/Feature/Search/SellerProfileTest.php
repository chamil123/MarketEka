<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Contracts\ReplyFacts;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Notifications\Actions\NoticeText;
use App\Modules\Notifications\Contracts\NoticeType;
use Illuminate\Testing\TestResponse;

/**
 * A seller's public profile (K-2-13, ACC-05, FR-A6): their name and kind, the trust facts of their
 * ads (K-4-09), and their live ads, the newest first. Nothing private; a member who never had an
 * ad on the site, or whose account is not active, has none.
 */
function sellerProfile(string $id, string $query = ''): TestResponse
{
    return test()->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => 'en'])->getJson("/api/v1/sellers/{$id}{$query}");
}

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Chathura P.', 'created_at' => now()->subMonths(9)]);
});

it('shows a seller with their trust facts and live ads, the newest first, a page at a time', function (): void {
    config(['search.seller.per_page' => 2]);
    $old = chatAd($this->seller, ['title' => 'Honda Fit 2014', 'published_at' => now()->subDays(9)]);
    $middle = chatAd($this->seller, ['title' => 'Toyota Axio 2017', 'published_at' => now()->subDays(3)]);
    $new = chatAd($this->seller, ['title' => 'Suzuki Alto 2019', 'published_at' => now()->subDay()]);
    chatAd($this->seller, ['title' => 'Sold one', 'status' => ListingStatus::Sold, 'sold_at' => now()]);
    chatAd($this->seller, ['title' => 'Held one', 'held_at' => now()]);

    $first = sellerProfile($this->seller->public_id)->assertOk()
        ->assertJsonPath('data.id', $this->seller->public_id)
        ->assertJsonPath('data.name', 'Chathura P.')
        ->assertJsonPath('data.kind', 'private')
        ->assertJsonPath('data.phone_verified', true)
        ->assertJsonPath('data.member_since', $this->seller->created_at?->toIso8601ZuluString())
        ->assertJsonPath('data.live_ads', 3)
        ->assertJsonPath('data.response', null)
        ->assertJsonPath('data.indexable', false)
        ->assertJsonPath('data.page', 1)
        ->assertJsonPath('data.last_page', 2)
        ->assertJsonPath('data.ads.0.id', $new->public_id)
        ->assertJsonPath('data.ads.0.seller_phone_verified', true)
        ->assertJsonPath('data.ads.1.id', $middle->public_id);
    expect($first->getContent())->not->toContain('+9477');

    sellerProfile($this->seller->public_id, '?page=2')->assertOk()->assertJsonCount(1, 'data.ads')->assertJsonPath('data.ads.0.id', $old->public_id);
    sellerProfile($this->seller->public_id, '?page=0')->assertStatus(422);

    config(['search.seller.index_from' => 3, 'features.reply_facts.default' => true]);
    app(TrustFacts::class)->recordReplies([$this->seller->id => new ReplyFacts(10, 9, 1_800)]);
    sellerProfile($this->seller->public_id)->assertJsonPath('data.indexable', true)->assertJsonPath('data.response', ['speed' => 'hour', 'rate' => 90]);
});

it('keeps the profile of a seller whose ads are sold or ended, with none to show', function (): void {
    chatAd($this->seller, ['status' => ListingStatus::Sold, 'sold_at' => now()]);

    sellerProfile($this->seller->public_id)->assertOk()->assertJsonPath('data.live_ads', 0)->assertJsonCount(0, 'data.ads')->assertJsonPath('data.last_page', 1);
});

it('has no profile for a member who never had an ad on the site, or whose account is not active', function (): void {
    chatAd($this->seller, ['status' => ListingStatus::PendingReview, 'published_at' => null]);
    sellerProfile($this->seller->public_id)->assertNotFound();
    sellerProfile('01M8FZX2RVG0TVW4JPENH73C27')->assertNotFound();

    chatAd($this->seller);
    sellerProfile($this->seller->public_id)->assertOk();
    $this->seller->update(['status' => MemberStatus::Suspended]);
    sellerProfile($this->seller->public_id)->assertNotFound();
});

it('points a report\'s notices about a member to their profile', function (): void {
    expect(NoticeText::path(NoticeType::ReportReceived, ['reference' => 'R', 'member' => $this->seller->public_id]))->toBe("/seller/{$this->seller->public_id}");
});
