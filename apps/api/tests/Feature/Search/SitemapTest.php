<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Search\Actions\RebuildIndex;
use Carbon\CarbonImmutable;

/**
 * The data of the website's XML sitemaps (K-3-16, 12 §3.4): live ads in files by id range, and
 * the results pages that hold ads with their counts.
 */
function sitemapAd(array $state = [], string $category = 'cars'): Listing
{
    return Listing::factory()->in($category)->create(['status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60), ...$state]);
}

it('lists the files that hold live ads, each dated by the last change in its range', function (): void {
    config(['listings.sitemap.ads_per_file' => 1_000_000]);
    $first = sitemapAd(['updated_at' => CarbonImmutable::parse('2026-11-20 08:00:00')]);
    $part = intdiv($first->id, 1_000_000);

    expect($this->getJson('/api/v1/sitemap/ads')->assertOk()->json('data'))->toBe([
        'per_file' => 1_000_000,
        'files' => [['part' => $part, 'lastmod' => '2026-11-20T08:00:00Z']],
    ]);

    // A sale in the range dates the file again, so a search engine reads it and drops the ad.
    $sold = sitemapAd(['updated_at' => CarbonImmutable::parse('2026-11-20 09:00:00')]);
    $sold->update(['status' => ListingStatus::Sold, 'sold_at' => now()]);
    expect($this->getJson('/api/v1/sitemap/ads')->json('data.files.0.lastmod'))->toBe($sold->refresh()->updated_at?->toIso8601ZuluString());

    // A file with no live ad left is not listed.
    $first->update(['status' => ListingStatus::Paused]);
    expect($this->getJson('/api/v1/sitemap/ads')->json('data.files'))->toBe([]);
});

it('lists one file\'s live ads with their address, date and cover photo', function (): void {
    config(['listings.sitemap.ads_per_file' => 1_000_000]);
    $ad = sitemapAd(['slug' => 'toyota-axio-2017', 'updated_at' => CarbonImmutable::parse('2026-11-29 10:00:00')]);
    $cover = ListingMedia::query()->create([
        'user_id' => $ad->user_id, 'listing_id' => $ad->id, 'status' => PhotoStatus::Ready, 'upload_type' => 'image/jpeg', 'upload_bytes' => 1,
        'storage_key' => 'photos/a.webp', 'thumb_key' => 'photos/a-thumb.webp', 'width' => 1200, 'height' => 900,
    ]);
    // Without Eloquent stamping the time of this save.
    Listing::withoutTimestamps(static fn () => $ad->update(['cover_media_id' => $cover->id, 'updated_at' => CarbonImmutable::parse('2026-11-29 10:00:00')]));
    sitemapAd(['status' => ListingStatus::Paused]);
    sitemapAd(['held_at' => now()]);
    $part = intdiv($ad->id, 1_000_000);

    $files = $this->getJson("/api/v1/sitemap/ads/{$part}")->assertOk()->json('data');
    expect($files)->toHaveCount(1)
        ->and($files[0])->toMatchArray(['id' => $ad->public_id, 'slug' => 'toyota-axio-2017', 'lastmod' => '2026-11-29T10:00:00Z'])
        ->and($files[0]['image'])->toContain("/media/ads/{$cover->public_id}/full")
        ->and($this->getJson('/api/v1/sitemap/ads/'.($part + 1))->assertOk()->json('data'))->toBe([]);
});

it('counts the ads of every results page that holds some', function (): void {
    $places = app(Places::class);
    $kandy = $places->bySlug('kandy');
    $peradeniya = $places->bySlug('peradeniya');
    $colombo = $places->bySlug('colombo');
    $axio = ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio'];
    $inKandy = ['province_id' => $kandy?->parentId, 'district_id' => $kandy?->id, 'city_id' => $peradeniya?->id];
    sitemapAd(['attribute_values' => $axio, ...$inKandy]);
    sitemapAd(['attribute_values' => $axio, ...$inKandy]);
    sitemapAd(['attribute_values' => ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_fit'], 'province_id' => $colombo?->parentId, 'district_id' => $colombo?->id]);
    sitemapAd(['ad_type' => AdType::Rent, ...$inKandy], 'houses-rent');
    app(RebuildIndex::class)->run();

    $pages = collect($this->getJson('/api/v1/sitemap/pages')->assertOk()->json('data'));
    $count = static fn (?string $place, ?string $category, array $item = []): ?int => $pages->first(static fn (array $p): bool => $p['place'] === $place && $p['category'] === $category && $p['item'] === $item)['count'] ?? null;

    expect($count('kandy', null))->toBe(3)
        ->and($count('peradeniya', null))->toBe(3)
        ->and($count(null, 'vehicles'))->toBe(3)
        ->and($count(null, 'cars'))->toBe(3)
        ->and($count('kandy', 'cars'))->toBe(2)
        ->and($count('peradeniya', 'cars'))->toBe(2)
        ->and($count('colombo', 'cars'))->toBe(1)
        ->and($count('kandy', 'houses-rent'))->toBe(1)
        ->and($count(null, 'cars', ['toyota']))->toBe(2)
        ->and($count(null, 'cars', ['toyota', 'toyota_axio']))->toBe(2)
        ->and($count(null, 'cars', ['honda', 'honda_fit']))->toBe(1)
        // A category with no ads, or a category's items of another category, are not pages.
        ->and($count(null, 'vans'))->toBeNull()
        ->and($count(null, 'houses-rent', ['toyota']))->toBeNull();
});

it('keeps search engines out of the API and the back office, but not the ads\' photos', function (): void {
    $robots = (string) file_get_contents(public_path('robots.txt'));

    expect($robots)->toContain("Allow: /api/v1/media/ads/\n")
        ->and($robots)->toContain("Disallow: /\n");
});

it('lists the sellers whose profile may be indexed: active, with enough live ads (K-2-13)', function (): void {
    config(['search.seller.index_from' => 2]);
    $live = ['status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(30)];
    $dealer = User::factory()->create();
    $few = User::factory()->create();
    $suspended = User::factory()->create(['status' => MemberStatus::Suspended]);
    foreach ([$dealer, $dealer, $few, $suspended, $suspended] as $seller) {
        Listing::factory()->create(['user_id' => $seller->id, ...$live]);
    }
    // A held ad and a paused one do not count.
    Listing::factory()->create(['user_id' => $few->id, ...$live, 'held_at' => now()]);
    Listing::factory()->create(['user_id' => $few->id, ...$live, 'status' => ListingStatus::Paused]);

    $this->getJson('/api/v1/sitemap/sellers')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $dealer->public_id)
        ->assertJsonPath('data.0.lastmod', fn (?string $time) => $time !== null);
});
