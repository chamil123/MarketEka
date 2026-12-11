<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\Indexer;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\Facet;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Contracts\SearchResult;
use App\Modules\Search\Contracts\SearchSort;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Engine\EngineQuery;
use App\Modules\Search\Engine\MeilisearchEngine;
use App\Modules\Search\Engine\SearchEngine;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * The Meilisearch driver (K-3-01). The first tests check what it sends, with a fake HTTP client.
 * The others run against a real Meilisearch 1.58 when MEILISEARCH_TEST_HOST is set (and
 * MEILISEARCH_TEST_KEY), each in indexes of its own prefix, deleted afterwards:
 *
 *   docker run -d --rm -p 127.0.0.1:17700:7700 -e MEILI_MASTER_KEY=test-master-key-local-only getmeili/meilisearch:v1.58.0
 *   MEILISEARCH_TEST_HOST=http://127.0.0.1:17700 MEILISEARCH_TEST_KEY=test-master-key-local-only vendor/bin/pest tests/Feature/Search/MeilisearchEngineTest.php
 */
it('writes the filter syntax Meilisearch reads', function (): void {
    expect(MeilisearchEngine::condition(['city_id', '=', 12]))->toBe('city_id = 12')
        ->and(MeilisearchEngine::condition(['ad_type', 'in', ['sell', 'rent']]))->toBe('ad_type IN ["sell", "rent"]')
        ->and(MeilisearchEngine::condition(['price_minor', '>=', 100_000]))->toBe('price_minor >= 100000')
        ->and(MeilisearchEngine::condition(['attr.engine_l', '<=', 1.5]))->toBe('attr.engine_l <= 1.5')
        ->and(MeilisearchEngine::condition(['negotiable', '=', true]))->toBe('negotiable = true')
        ->and(MeilisearchEngine::condition(['attr.model', '=', 'say "hi" \\ bye']))->toBe('attr.model = "say \\"hi\\" \\\\ bye"');
});

it('sends each write with the key and waits for its task to be applied', function (): void {
    Http::fake([
        'search.test/indexes/ads/documents' => Http::response(['taskUid' => 7], 202),
        'search.test/tasks/7' => Http::sequence()->push(['uid' => 7, 'status' => 'processing'])->push(['uid' => 7, 'status' => 'succeeded']),
        'search.test/indexes/ads/search' => Http::response(['hits' => [['public_id' => 'A1']], 'estimatedTotalHits' => 1, 'processingTimeMs' => 3]),
    ]);
    $engine = new MeilisearchEngine('http://search.test', 'secret');

    $engine->upsert('ads', [['id' => 1, 'public_id' => 'A1']]);
    $found = $engine->search('ads', new EngineQuery('toyota', [['city_id', '=', 5]], ['published_at:desc'], 10, 20, ['public_id']));

    expect($found->hits)->toBe([['public_id' => 'A1']])->and($found->total)->toBe(1)->and($found->tookMs)->toBe(3);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://search.test/indexes/ads/documents'
        && $request->method() === 'POST' && $request->hasHeader('Authorization', 'Bearer secret') && $request->data() === [['id' => 1, 'public_id' => 'A1']]);
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/search') && $request->data() === [
        'q' => 'toyota', 'filter' => ['city_id = 5'], 'sort' => ['published_at:desc'], 'limit' => 10, 'offset' => 20, 'attributesToRetrieve' => ['public_id'],
    ]);
    Http::assertSentCount(4);
});

it('gives up on an engine it cannot reach within the connect timeout, so searches fall back at once', function (): void {
    // TEST-NET-1 (RFC 5737): nothing answers there, so only the connect timeout ends the wait.
    $engine = new MeilisearchEngine('http://192.0.2.1:7700', timeout: 5, connectTimeout: 0.5);
    $started = microtime(true);

    expect($engine->available())->toBeFalse()
        ->and(microtime(true) - $started)->toBeLessThan(2.0);
});

it('reports a failed task, a refusal and an engine that cannot be reached', function (): void {
    Http::fake([
        'search.test/swap-indexes' => Http::response(['taskUid' => 9], 202),
        'search.test/tasks/9' => Http::response(['uid' => 9, 'status' => 'failed', 'error' => ['code' => 'index_not_found']]),
        'search.test/indexes/missing/stats' => Http::response(['code' => 'index_not_found'], 404),
        'search.test/indexes/gone' => Http::response(['taskUid' => 10], 202),
        'search.test/tasks/10' => Http::response(['uid' => 10, 'status' => 'failed', 'error' => ['code' => 'index_not_found']]),
        'search.test/health' => fn () => throw new ConnectionException('refused'),
    ]);
    $engine = new MeilisearchEngine('http://search.test');

    expect(fn () => $engine->swap('a', 'b'))->toThrow(SearchUnavailable::class, 'task 9 failed: index_not_found')
        ->and(fn () => $engine->count('missing'))->toThrow(SearchUnavailable::class, 'refused GET indexes/missing/stats: 404 index_not_found')
        ->and($engine->available())->toBeFalse();
    // Dropping an index that is not there is fine.
    $engine->drop('gone');
});

describe('against Meilisearch', function (): void {
    beforeEach(function (): void {
        $host = env('MEILISEARCH_TEST_HOST');
        if (! is_string($host) || $host === '') {
            $this->markTestSkipped('Set MEILISEARCH_TEST_HOST to run against a real Meilisearch.');
        }
        config(['search.engine' => 'meilisearch', 'search.prefix' => 't'.bin2hex(random_bytes(4)).'_']);
        $key = env('MEILISEARCH_TEST_KEY');
        app()->instance(SearchEngine::class, new MeilisearchEngine($host, is_string($key) ? $key : null));
    });

    afterEach(function (): void {
        $engine = app(SearchEngine::class);
        foreach ($engine->indexes((string) config('search.prefix')) as $index) {
            $engine->drop($index);
        }
    });

    function meiliAd(string $title, array $values = [], array $state = []): Listing
    {
        return Listing::factory()->create([
            'title' => $title, 'attribute_values' => $values, 'status' => ListingStatus::Live,
            'published_at' => now(), 'expires_at' => now()->addDays(60), ...$state,
        ]);
    }

    it('rebuilds, finds in any script with typos, filters on the category fields, and follows changes', function (): void {
        $colombo = app(Places::class)->district('colombo');
        $aqua = meiliAd('Lassana Toyota Aqua 2015', ['vehicle_brand' => 'toyota', 'fuel' => 'hybrid', 'year_made' => 2015], ['district_id' => $colombo?->id]);
        $fit = meiliAd('Honda Fit GP5 2014', ['vehicle_brand' => 'honda', 'fuel' => 'petrol', 'year_made' => 2014]);

        expect(app(RebuildIndex::class)->run()['ads'])->toBe(2);
        $search = app(ListingSearch::class);

        expect($search->search(new SearchQuery('ලස්සන'))->publicIds)->toBe([$aqua->public_id])
            ->and($search->search(new SearchQuery('toyta aqa'))->publicIds)->toBe([$aqua->public_id])
            ->and($search->search(new SearchQuery('honda'))->publicIds)->toBe([$fit->public_id])
            ->and($search->search(new SearchQuery('', placeId: $colombo?->id))->publicIds)->toBe([$aqua->public_id]);

        $engine = app(SearchEngine::class);
        $index = config('search.prefix').'listings_lk';
        $hybrid = $engine->search($index, new EngineQuery('', [['attr.fuel', '=', 'hybrid']], fields: ['public_id']));
        $recent = $engine->search($index, new EngineQuery('', [['attr.year_made', '>=', 2015]], ['published_at:desc'], fields: ['public_id']));
        expect(array_column($hybrid->hits, 'public_id'))->toBe([$aqua->public_id])
            ->and(array_column($recent->hits, 'public_id'))->toBe([$aqua->public_id]);

        // A change through the indexer; then a second rebuild swaps with the existing index.
        $fit->update(['status' => ListingStatus::Paused]);
        app(Indexer::class)->queue([$fit->id]);
        app(Indexer::class)->sync();
        expect($search->search(new SearchQuery('honda'))->publicIds)->toBe([])
            ->and(app(RebuildIndex::class)->run()['ads'])->toBe(1)
            ->and($engine->indexes((string) config('search.prefix')))->toBe([$index])
            ->and($engine->count($index))->toBe(1);
    });

    it('counts the ads found by the values of the category\'s fields, each chosen filter without itself (K-3-06)', function (): void {
        $forms = app(AttributeRules::class);
        $form = $forms->form('cars');
        $colombo = app(Places::class)->bySlug('colombo');
        $aqua = Listing::factory()->in('cars')->create(['title' => 'Toyota Aqua', 'attribute_values' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_aqua', 'fuel' => 'hybrid', 'exchange' => true], 'province_id' => $colombo?->parentId, 'district_id' => $colombo?->id, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60)]);
        Listing::factory()->in('cars')->create(['title' => 'Toyota Axio', 'attribute_values' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'fuel' => 'petrol', 'exchange' => false], 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60)]);
        Listing::factory()->in('cars')->create(['title' => 'Honda Fit', 'attribute_values' => ['vehicle_brand' => 'honda', 'fuel' => 'hybrid'], 'seller_kind' => 'trader', 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60)]);
        app(RebuildIndex::class)->run();

        $ask = static fn (array $address): SearchResult => app(ListingSearch::class)->search(new SearchQuery(
            categoryId: $form?->categoryId, filters: $form === null ? [] : $forms->filters($form, $address), facets: true,
        ));

        // `attr` is filterable as a whole: each `attr.<field>` can be counted without naming it in the settings.
        $all = $ask([]);
        expect($all->total)->toBe(3)
            ->and($all->facet('fuel')?->counts)->toEqual(['hybrid' => 2, 'petrol' => 1])
            ->and($all->facet('exchange')?->counts)->toEqual(['true' => 1, 'false' => 1])
            ->and($all->facet(Facet::SELLER_KIND, false)?->counts)->toEqual(['private' => 2, 'trader' => 1])
            ->and($all->facet(Facet::CATEGORY, false)?->counts)->toEqual([$form?->categoryId => 3])
            // By district (K-3-07): an ad without one is not counted.
            ->and($all->facet(Facet::PLACE, false)?->counts)->toEqual([$colombo?->id => 1]);

        // Several queries in one request (multi-search).
        $chosen = $ask(['fuel' => 'hybrid', 'vehicle_brand' => 'toyota']);
        expect($chosen->publicIds)->toBe([$aqua->public_id])
            ->and($chosen->facet('fuel')?->counts)->toEqual(['hybrid' => 1, 'petrol' => 1])
            ->and($chosen->facet('vehicle_brand')?->counts)->toEqual(['toyota' => 1, 'honda' => 1])
            ->and($chosen->facet('vehicle_model')?->counts)->toEqual(['toyota_aqua' => 1]);
    });

    it('ranks equal matches by day, then quality, then time, and sorts by price with ads without one last (K-3-08)', function (): void {
        // The same words in every ad. Days are Colombo days (UTC+5:30).
        $at = static fn (string $utc, ?int $quality, ?int $rupees = 1_000_000): Listing => Listing::factory()->create([
            'title' => 'Toyota Axio', 'quality_score' => $quality, 'price_minor' => $rupees === null ? null : $rupees * 100,
            'status' => ListingStatus::Live, 'published_at' => $utc, 'expires_at' => now()->addDays(60),
        ]);
        $good = $at('2026-11-29 03:00:00', 90, 5_000_000);
        $newerWorse = $at('2026-11-29 06:00:00', 30, 2_000_000);
        $unscored = $at('2026-11-29 05:00:00', null, null);
        $yesterdayBest = $at('2026-11-28 06:00:00', 100, 3_000_000);
        app(RebuildIndex::class)->run();
        $ids = static fn (Listing ...$ads): array => array_map(static fn (Listing $ad): string => $ad->public_id, $ads);
        $search = app(ListingSearch::class);

        foreach (['toyota axio', ''] as $words) {
            expect($search->search(new SearchQuery($words))->publicIds)->toBe($ids($good, $newerWorse, $unscored, $yesterdayBest));
        }
        expect($search->search(new SearchQuery('axio', sort: SearchSort::Newest))->publicIds)->toBe($ids($newerWorse, $unscored, $good, $yesterdayBest))
            ->and($search->search(new SearchQuery('axio', sort: SearchSort::PriceAsc))->publicIds)->toBe($ids($newerWorse, $yesterdayBest, $good, $unscored))
            ->and($search->search(new SearchQuery('axio', sort: SearchSort::PriceDesc))->publicIds)->toBe($ids($good, $yesterdayBest, $newerWorse, $unscored));
    });
});
