<?php

declare(strict_types=1);

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\IndexLayout;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Contracts\SearchSort;
use App\Modules\Search\Engine\ArrayEngine;
use App\Modules\Search\Engine\SearchEngine;
use Carbon\CarbonImmutable;

/**
 * Sorting and the ranking's inputs (K-3-08, SRC-05). The in-memory engine applies a chosen order;
 * the index's own ranking (freshness by day, then quality) is checked against Meilisearch in
 * MeilisearchEngineTest.
 */
function sortedAd(string $title, ?int $rupees, string $published, ?int $quality = 50): Listing
{
    return Listing::factory()->create([
        'title' => $title, 'price_minor' => $rupees === null ? null : $rupees * 100, 'quality_score' => $quality,
        'status' => ListingStatus::Live, 'published_at' => CarbonImmutable::parse($published), 'expires_at' => now()->addDays(60),
    ]);
}

function liveIndex(): ArrayEngine
{
    $engine = app(SearchEngine::class);
    assert($engine instanceof ArrayEngine);

    return $engine;
}

beforeEach(function (): void {
    $this->old = sortedAd('Toyota Axio old', 4_000_000, '2026-11-20 08:00:00');
    $this->cheap = sortedAd('Toyota Axio cheap', 3_000_000, '2026-11-28 08:00:00');
    $this->noPrice = sortedAd('Toyota Axio wanted', null, '2026-11-29 08:00:00');
    $this->dear = sortedAd('Toyota Axio dear', 9_000_000, '2026-11-27 08:00:00');
    $this->sameAsCheap = sortedAd('Toyota Axio also cheap', 3_000_000, '2026-11-26 08:00:00');
    app(RebuildIndex::class)->run();
});

function order(SearchSort $sort, string $text = ''): array
{
    return app(ListingSearch::class)->search(new SearchQuery($text, sort: $sort))->publicIds;
}

it('sorts by newest, and by price either way with ads without a price last', function (): void {
    $ids = static fn (Listing ...$ads): array => array_map(static fn (Listing $ad): string => $ad->public_id, $ads);

    expect(order(SearchSort::Newest))->toBe($ids($this->noPrice, $this->cheap, $this->dear, $this->sameAsCheap, $this->old))
        // The same price: the newer first.
        ->and(order(SearchSort::PriceAsc))->toBe($ids($this->cheap, $this->sameAsCheap, $this->old, $this->dear, $this->noPrice))
        ->and(order(SearchSort::PriceDesc))->toBe($ids($this->dear, $this->old, $this->cheap, $this->sameAsCheap, $this->noPrice))
        // With words, the order applies to the ads found.
        ->and(order(SearchSort::PriceAsc, 'cheap'))->toBe($ids($this->cheap, $this->sameAsCheap));
});

it('gives the index the ranking: words, the chosen order, the other text rules, then day, quality and time', function (): void {
    $settings = liveIndex()->settings(app(IndexLayout::class)->live());

    expect($settings['rankingRules'])->toBe(IndexLayout::RANKING)
        ->and(IndexLayout::RANKING)->toBe(['words', 'sort', 'typo', 'proximity', 'attribute', 'exactness', 'fresh_day:desc', 'quality:desc', 'listed_at:desc'])
        ->and($settings['sortableAttributes'])->toContain('price_minor', 'published_at', 'listed_at');
});

it('indexes the day an ad was published in Sri Lanka, and its quality score', function (): void {
    // 20:00 in UTC is 01:30 the next day in Colombo.
    $late = sortedAd('Late at night', 100_000, '2026-11-29 20:00:00', 72);
    $unscored = sortedAd('Not scored yet', 100_000, '2026-11-29 10:00:00', null);
    app(RebuildIndex::class)->run();
    $documents = liveIndex()->documents(app(IndexLayout::class)->live());

    expect($documents[$late->id]['fresh_day'])->toBe(20261130)
        ->and($documents[$late->id]['quality'])->toBe(72)
        ->and($documents[$unscored->id]['fresh_day'])->toBe(20261129)
        ->and($documents[$unscored->id]['quality'])->toBeNull();
});

it('takes the order from the address and says which order it used', function (): void {
    $data = $this->getJson('/api/v1/search?sort=price_desc')->assertOk()->json('data');
    expect($data['sort'])->toBe('price_desc')
        ->and($data['ads'][0]['id'])->toBe($this->dear->public_id)
        ->and(end($data['ads'])['id'])->toBe($this->noPrice->public_id);

    // No order, or one that is not, is the best match.
    expect($this->getJson('/api/v1/search')->json('data.sort'))->toBe('relevance')
        ->and($this->getJson('/api/v1/search?sort=cheapest')->assertOk()->json('data.sort'))->toBe('relevance');
});
