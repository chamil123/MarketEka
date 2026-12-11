<?php

declare(strict_types=1);

use App\Modules\Billing\Contracts\Orders;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Engine\ArrayEngine;
use App\Modules\Search\Engine\SearchEngine;

/**
 * Paid placements in search (K-6-06; BR8, 13 §4.1): a bump moves an ad up the "newest" order, an
 * Urgent label is on its card and has a filter, Top ads fill at most two labelled slots above the
 * results of the first page, and Featured ads fill their own row. Each ends at its time without
 * the index being touched.
 */
function placedAd(string $title, string $published, array $state = []): Listing
{
    $colombo = app(Places::class)->district('colombo');

    return Listing::factory()->in('cars')->create([
        'title' => $title, 'status' => ListingStatus::Live, 'published_at' => now()->modify($published), 'expires_at' => now()->addDays(50),
        'district_id' => $colombo?->id, 'province_id' => $colombo?->parentId, ...$state,
    ]);
}

function give(Listing $ad, string $product): void
{
    app(Orders::class)->grantBoost($ad->public_id, $product, test()->staffId, 'Launch week gift for early sellers');
}

/** @return array<string, mixed> */
function results(string $query): array
{
    return (array) test()->getJson("/api/v1/search?{$query}", ['X-Locale' => 'en'])->assertOk()->json('data');
}

beforeEach(function (): void {
    $this->freezeTime();
    $this->staffId = staffMember(StaffRole::Administrator)->id;
    $this->newest = placedAd('Toyota Aqua', '-1 hour');
    $this->middle = placedAd('Honda Fit', '-1 day');
    $this->oldest = placedAd('Nissan Leaf', '-5 days');
});

it('moves a bumped ad to the top of the newest order, with the database too', function (): void {
    give($this->oldest, 'bump');
    app(RebuildIndex::class)->run();

    expect(array_column(results('category=cars&sort=newest')['ads'], 'id'))->toBe([$this->oldest->public_id, $this->newest->public_id, $this->middle->public_id])
        ->and($this->oldest->refresh()->updated_at?->greaterThan(now()))->toBeFalse();

    $engine = app(SearchEngine::class);
    assert($engine instanceof ArrayEngine);
    $engine->down = true;
    expect(array_column(results('category=cars&sort=newest')['ads'], 'id'))->toBe([$this->oldest->public_id, $this->newest->public_id, $this->middle->public_id]);
});

it('labels an Urgent ad, filters by it, and lets the label end by itself', function (): void {
    give($this->middle, 'urgent_7d');
    app(RebuildIndex::class)->run();

    $all = results('category=cars');
    $toggle = collect($all['filters'])->firstWhere('key', 'urgent');
    expect($toggle['kind'] ?? null)->toBe('toggle')
        ->and($toggle['count'] ?? null)->toBe(1)
        ->and(collect($all['ads'])->firstWhere('id', $this->middle->public_id)['urgent'] ?? null)->toBeTrue()
        ->and(collect($all['ads'])->firstWhere('id', $this->newest->public_id)['urgent'] ?? null)->toBeFalse();

    expect(array_column(results('category=cars&urgent=1')['ads'], 'id'))->toBe([$this->middle->public_id]);
    $this->getJson("/api/v1/ads/{$this->middle->public_id}")->assertOk()->assertJsonPath('data.urgent', true);

    $this->travel(8)->days();
    expect(results('category=cars&urgent=1')['total'])->toBe(0)
        ->and(collect(results('category=cars')['filters'])->firstWhere('key', 'urgent'))->toBeNull();
});

it('fills at most two Top slots on the first page, from the ads that match, until they end', function (): void {
    $fourth = placedAd('Suzuki Wagon R', '-2 days', ['district_id' => app(Places::class)->district('kandy')?->id]);
    give($this->oldest, 'top_7d');
    give($this->middle, 'top_7d');
    give($fourth, 'top_7d'); // another district: its own slots, so it runs now too
    app(RebuildIndex::class)->run();

    $top = array_column(results('category=cars')['top'], 'id');
    expect($top)->toHaveCount(2)
        ->and($top)->each->toBeIn([$this->oldest->public_id, $this->middle->public_id, $fourth->public_id])
        // The ads found are not changed by the slots.
        ->and(results('category=cars&sort=newest')['ads'][0]['id'])->toBe($this->newest->public_id)
        ->and(array_column(results('category=cars&place=colombo')['top'], 'id'))->toEqualCanonicalizing([$this->oldest->public_id, $this->middle->public_id])
        ->and(results('category=cars&q=honda')['top'][0]['id'] ?? null)->toBe($this->middle->public_id)
        ->and(results('category=cars&page=2')['top'])->toBe([]);

    $this->travel(8)->days();
    expect(results('category=cars')['top'])->toBe([]);
});

it('gives the Featured row, for every category or one', function (): void {
    give($this->newest, 'featured_7d');
    app(RebuildIndex::class)->run();

    $this->getJson('/api/v1/featured')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->newest->public_id);
    $this->getJson('/api/v1/featured?category=vehicles')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/featured?category=mobiles')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/featured?category=no-such-thing')->assertNotFound();
});
