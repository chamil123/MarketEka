<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\QueryLog;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Models\SearchQueryCount;
use App\Shared\Retention\Retention;
use Illuminate\Support\Facades\DB;

/**
 * Suggestions as the buyer types (K-3-09): the catalogue's categories, brands and models, then
 * popular searches from daily counts that never say who searched.
 */
function suggestFor(string $typed, string $locale = 'en'): array
{
    return test()->getJson('/api/v1/search/suggest?q='.urlencode($typed), ['X-Locale' => $locale])->assertOk()->json('data');
}

/** The words searched by this many different searchers. */
function searchedTimes(string $words, int $times, bool $found = true): void
{
    for ($i = 0; $i < $times; $i++) {
        app(QueryLog::class)->record($words, $found, "ip:10.0.0.{$i}");
    }
}

it('suggests a model in its category with its filters chosen, and categories by name', function (): void {
    $axio = suggestFor('axio')[0];
    expect($axio)->toBe([
        'kind' => 'item', 'label' => 'Toyota Axio', 'context' => ['Vehicles', 'Cars'],
        'target' => ['q' => null, 'category' => 'cars', 'filters' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio']],
    ]);

    $cars = collect(suggestFor('කාර්', 'si'))->firstWhere('kind', 'category');
    expect($cars)->toMatchArray(['label' => 'කාර්', 'context' => ['වාහන'], 'target' => ['q' => null, 'category' => 'cars', 'filters' => []]])
        ->and(suggestFor('a'))->toBe([])
        ->and(count(suggestFor('to')))->toBeLessThanOrEqual(8);
});

it('suggests searches others made that found ads, once found often enough lately', function (): void {
    searchedTimes('Aqua hybrid 2015', 3);
    searchedTimes('aqua highlands', 2);           // found too rarely
    searchedTimes('aqua hotel', 5, found: false);  // never found anything

    $queries = collect(suggestFor('aqua h'))->where('kind', 'query')->values()->all();
    expect($queries)->toBe([['kind' => 'query', 'label' => 'aqua hybrid 2015', 'context' => [], 'target' => ['q' => 'aqua hybrid 2015', 'category' => null, 'filters' => []]]]);

    // Counted over the last 30 days only.
    DB::table('search_query_counts')->update(['day' => now()->subDays(31)->toDateString()]);
    expect(collect(suggestFor('aqua h'))->where('kind', 'query')->all())->toBe([]);
});

it('matches popular searches in any script, and leaves out one the catalogue already offers', function (): void {
    searchedTimes('ටොයොටා ඇක්වා', 3);   // the key of "toyota akva"…
    searchedTimes('toyota axio', 3);    // the same as the catalogue's Toyota Axio

    expect(collect(suggestFor('toyota a'))->where('kind', 'query')->pluck('label')->all())->toContain('ටොයොටා ඇක්වා')
        ->and(collect(suggestFor('ටොයොටා'))->where('kind', 'query')->pluck('label')->all())->toContain('ටොයොටා ඇක්වා');

    // Where the catalogue shows Toyota Axio, the same words typed by others are not repeated.
    $axio = collect(suggestFor('toyota ax'));
    expect($axio->where('kind', 'item')->pluck('label')->all())->toContain('Toyota Axio')
        ->and($axio->where('kind', 'query')->pluck('label')->all())->not->toContain('toyota axio');
});

it('counts the same search in one row a day, whatever its spelling, and never what looks personal', function (): void {
    $log = app(QueryLog::class);
    $log->record('Toyota  Aqua', true, 'ip:10.0.0.1');
    $log->record('toyota aqua', false, 'ip:10.0.0.2');
    foreach (['call 077 123 4567', '200012345678', 'me@example.com', 'see https://x.lk', 'www.cars.lk', str_repeat('car ', 7), str_repeat('a', 61)] as $personal) {
        $log->record($personal, true, 'ip:10.0.0.1');
    }

    $rows = SearchQueryCount::query()->get();
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->only(['text', 'searches', 'found', 'found_by', 'script']))->toBe(['text' => 'toyota aqua', 'searches' => 2, 'found' => 1, 'found_by' => 1, 'script' => 'latn'])
        // Nothing about who searched.
        ->and(array_keys($rows[0]->getAttributes()))->toEqualCanonicalizing(['id', 'market_id', 'day', 'query_key', 'text', 'script', 'searches', 'found', 'found_by', 'created_at', 'updated_at']);
});

it('counts different searchers, not searches: one person repeating words cannot make them a suggestion', function (): void {
    $log = app(QueryLog::class);
    for ($i = 0; $i < 20; $i++) {
        $log->record('aqua hacked words', true, 'ip:203.0.113.9');
    }
    expect(SearchQueryCount::query()->sole()->only(['searches', 'found', 'found_by']))->toBe(['searches' => 20, 'found' => 20, 'found_by' => 1])
        ->and(collect(suggestFor('aqua ha'))->where('kind', 'query')->all())->toBe([]);

    // The same searcher again on other days counts again: a search people keep making.
    foreach ([1, 2] as $day) {
        $this->travel(1)->days();
        $log->record('aqua hacked words', true, 'ip:203.0.113.9');
    }
    expect((int) SearchQueryCount::query()->sum('found_by'))->toBe(3);
});

it('counts the website\'s server as one searcher, and a visitor calling the API by their address', function (): void {
    Listing::factory()->in('cars')->create(['title' => 'Toyota Aqua', 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60)]);
    app(RebuildIndex::class)->run();
    config(['limits.website_key' => str_repeat('k', 40)]);

    foreach (['toyota', 'Toyota', 'TOYOTA'] as $words) {
        $this->getJson('/api/v1/search?q='.$words, ['X-Site-Key' => str_repeat('k', 40)])->assertOk();
    }
    foreach (['198.51.100.7', '198.51.100.8', '198.51.100.8'] as $address) {
        $this->withServerVariables(['REMOTE_ADDR' => $address])->getJson('/api/v1/search?q=toyota')->assertOk();
    }

    expect(SearchQueryCount::query()->sole()->only(['searches', 'found_by']))->toBe(['searches' => 6, 'found_by' => 3]);
});

it('counts the first page of each search with words, and whether it found ads', function (): void {
    Listing::factory()->in('cars')->create(['title' => 'Toyota Aqua', 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60)]);
    app(RebuildIndex::class)->run();

    $this->getJson('/api/v1/search?q=Toyota')->assertOk();
    $this->getJson('/api/v1/search?q=toyota&page=2')->assertOk();
    $this->getJson('/api/v1/search?q=qqqzzz')->assertOk();
    $this->getJson('/api/v1/search?category=cars')->assertOk();

    expect(SearchQueryCount::query()->orderBy('text')->get()->map->only(['text', 'searches', 'found'])->all())->toBe([
        ['text' => 'qqqzzz', 'searches' => 1, 'found' => 0],
        ['text' => 'toyota', 'searches' => 1, 'found' => 1],
    ]);
});

it('hints at the item the words name, in its category with its filters, when no category is chosen', function (): void {
    $kandy = app(Places::class)->bySlug('kandy');
    Listing::factory()->in('cars')->create([
        'title' => 'Axio 2016 for sale', 'attribute_values' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio'],
        'district_id' => $kandy?->id, 'province_id' => $kandy?->parentId,
        'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
    ]);
    app(RebuildIndex::class)->run();

    expect($this->getJson('/api/v1/search?q=axio')->assertOk()->json('data.hint'))->toBe([
        'kind' => 'item', 'label' => 'Toyota Axio', 'context' => ['Vehicles', 'Cars'],
        'target' => ['q' => null, 'category' => 'cars', 'filters' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio']],
        'count' => 1,
    ])
        ->and($this->getJson('/api/v1/search?q=axio&place=kandy')->json('data.hint.count'))->toBe(1)
        // Not where it finds nothing, nor once a category is chosen, nor for words that name no item.
        ->and($this->getJson('/api/v1/search?q=axio&place=colombo')->json('data.hint'))->toBeNull()
        ->and($this->getJson('/api/v1/search?q=axio&category=cars')->json('data.hint'))->toBeNull()
        ->and($this->getJson('/api/v1/search?q=lassana')->json('data.hint'))->toBeNull();
});

it('deletes counts older than 13 months', function (): void {
    searchedTimes('toyota aqua', 1);
    searchedTimes('honda fit', 1);
    DB::table('search_query_counts')->where('text', 'honda fit')->update(['day' => Retention::before('query_counts')->subDay()->toDateString()]);

    $this->artisan('retention:run')->assertSuccessful();

    expect(SearchQueryCount::query()->pluck('text')->all())->toBe(['toyota aqua']);
});
