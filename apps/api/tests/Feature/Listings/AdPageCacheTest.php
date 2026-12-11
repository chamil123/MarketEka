<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\SellerAds;
use App\Modules\Trust\Contracts\Moderation;
use App\Shared\Web\WebsiteCache;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The website's caches forget an ad's page when the ad changes (K-3-18, 10 §6): every website
 * server first (signed), then the edge (Cloudflare, by URL, in the three languages).
 */
beforeEach(function (): void {
    config([
        'website.url' => 'https://marketeka.test',
        'website.hooks' => ['http://web-1.internal/hooks/cache', 'http://web-2.internal/hooks/cache'],
        'website.hook_secret' => 'test-hook-secret',
        'website.edge' => 'cloudflare',
        'website.cloudflare.zone' => 'zone123',
        'website.cloudflare.token' => 'cf-token',
    ]);
    Http::fake([
        'web-*.internal/*' => Http::response(null, 204),
        'api.cloudflare.com/*' => Http::response(['success' => true, 'errors' => []]),
    ]);
});

/** @return list<Request> */
function sentTo(string $host): array
{
    return Http::recorded()->map(fn (array $pair): Request => $pair[0])->filter(fn (Request $r): bool => str_contains($r->url(), $host))->values()->all();
}

it('tells every website server, signed, then drops the ad\'s pages at the edge, when it goes live', function (): void {
    $this->freezeTime();
    $seller = User::factory()->create();
    $ad = sentForReview($seller, ['slug' => 'toyota-axio-2017']);
    Http::assertNothingSent(); // in review: its page was not on the site before either

    app(Moderation::class)->approve($ad->public_id, staffMember(StaffRole::Moderator)->id);

    $hooks = sentTo('.internal');
    expect($hooks)->toHaveCount(2);
    foreach ($hooks as $hook) {
        $timestamp = (int) $hook->header('X-Marketeka-Timestamp')[0];
        expect($hook->method())->toBe('POST')
            ->and($timestamp)->toBe(now()->getTimestamp())
            ->and($hook->header('X-Marketeka-Signature')[0])->toBe('sha256='.WebsiteCache::signature($hook->body(), $timestamp, 'test-hook-secret'))
            ->and(json_decode($hook->body(), true))->toBe(['event' => 'ads.changed', 'ads' => [['id' => $ad->public_id, 'slug' => 'toyota-axio-2017']], 'sellers' => [$seller->public_id]]);
    }

    $purge = sentTo('api.cloudflare.com');
    expect($purge)->toHaveCount(1)
        ->and($purge[0]->url())->toBe('https://api.cloudflare.com/client/v4/zones/zone123/purge_cache')
        ->and($purge[0]->hasHeader('Authorization', 'Bearer cf-token'))->toBeTrue()
        ->and($purge[0]->data())->toBe(['files' => [
            "https://marketeka.test/en/ad/toyota-axio-2017-{$ad->public_id}",
            "https://marketeka.test/si/ad/toyota-axio-2017-{$ad->public_id}",
            "https://marketeka.test/ta/ad/toyota-axio-2017-{$ad->public_id}",
            // The seller's profile lists it too (K-2-13).
            "https://marketeka.test/en/seller/{$seller->public_id}",
            "https://marketeka.test/si/seller/{$seller->public_id}",
            "https://marketeka.test/ta/seller/{$seller->public_id}",
        ]]);

    // The servers forget first, so the edge's next request finds fresh data.
    $order = Http::recorded()->map(fn (array $pair): string => parse_url($pair[0]->url(), PHP_URL_HOST) ?: '')->values()->all();
    expect($order)->toBe(['web-1.internal', 'web-2.internal', 'api.cloudflare.com']);
});

it('forgets the page when the ad is sold, and the pages of every ad of a suspended seller', function (): void {
    $seller = User::factory()->create();
    $ads = [sentForReview($seller), sentForReview($seller), sentForReview($seller)];
    foreach ($ads as $ad) {
        app(Moderation::class)->approve($ad->public_id, staffMember(StaffRole::Moderator)->id);
    }
    Http::fake(['*' => Http::response(['success' => true])]); // a fresh record

    app(ListingStateMachine::class)->markSold($ads[0]->refresh(), $seller->id);
    expect(json_decode(sentTo('web-1')[0]->body(), true)['ads'][0]['id'])->toBe($ads[0]->public_id);

    Http::fake(['*' => Http::response(['success' => true])]);
    app(SellerAds::class)->hold($seller->id, true);
    expect(array_column(json_decode(sentTo('web-1')[0]->body(), true)['ads'], 'id'))->toEqualCanonicalizing(array_map(fn ($ad) => $ad->public_id, $ads))
        // Three ads and the seller's profile, in three languages.
        ->and(sentTo('api.cloudflare.com')[0]->data()['files'])->toHaveCount(12)
        ->and(json_decode(sentTo('web-1')[0]->body(), true)['sellers'])->toBe([$seller->public_id]);
});

it('sends nothing when no website server or edge is configured', function (): void {
    config(['website.hooks' => [], 'website.edge' => 'none']);
    $ad = sentForReview(User::factory()->create());

    app(Moderation::class)->approve($ad->public_id, staffMember(StaffRole::Moderator)->id);

    Http::assertNothingSent();
});

it('still drops the pages at the edge when a website server does not answer, and says so', function (): void {
    Log::spy();
    config(['website.hooks' => ['http://broken.example/hooks/cache']]);
    Http::fake(['broken.example/*' => Http::response(null, 500)]);

    app(WebsiteCache::class)->forgetAds([['id' => '01HZZZZZZZZZZZZZZZZZZZZZZZ', 'slug' => 'house-in-kandy']]);

    expect(sentTo('api.cloudflare.com'))->toHaveCount(1);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'did not forget') && $context['status'] === 500);
});
