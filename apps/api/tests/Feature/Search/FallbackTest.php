<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Engine\ArrayEngine;
use App\Modules\Search\Engine\FallbackEngine;
use App\Modules\Search\Engine\SearchEngine;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The database fallback (K-3-13, 10 §7): when the engine cannot answer, results pages and similar
 * ads come from MySQL. Browsing by category, place and the category's filters gives what the
 * engine gives; words match titles as written; the answer says `limited`, and the engine is asked
 * again after `search.fallback.retry_seconds`.
 */
function fallbackAd(string $category, string $title, array $values, array $state = []): Listing
{
    return Listing::factory()->in($category)->create([
        'title' => $title, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
        'attribute_values' => $values, ...$state,
    ]);
}

function fallbackEngine(): ArrayEngine
{
    $engine = app(SearchEngine::class);
    assert($engine instanceof ArrayEngine);

    return $engine;
}

/** @return array<string, mixed> */
function searchData(string $query): array
{
    return (array) test()->getJson("/api/v1/search?{$query}", ['X-Locale' => 'en'])->assertOk()->json('data');
}

/**
 * What a results page shows: the ads in order and every filter's counts.
 *
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function shown(array $data): array
{
    return [
        'total' => $data['total'],
        'ads' => array_column($data['ads'], 'id'),
        'categories' => $data['categories'],
        'places' => $data['places'],
        'filters' => collect($data['filters'])->mapWithKeys(fn (array $f): array => [$f['key'] => [$f['count'], collect($f['options'])->pluck('count', 'value')->sortKeys()->all()]])->sortKeys()->all(),
    ];
}

beforeEach(function (): void {
    $this->freezeTime();
    $colombo = app(Places::class)->district('colombo');
    $kandy = app(Places::class)->district('kandy');
    $this->aqua = fallbackAd('cars', 'Toyota Aqua hybrid', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_aqua', 'fuel' => 'hybrid', 'year_made' => 2016, 'exchange' => true], ['price_minor' => 650_000_000, 'district_id' => $colombo?->id, 'province_id' => $colombo?->parentId, 'published_at' => now()->subHours(1)]);
    $this->axio = fallbackAd('cars', 'ටොයොටා Axio 2012', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'fuel' => 'petrol', 'year_made' => 2012], ['price_minor' => 500_000_000, 'district_id' => $kandy?->id, 'province_id' => $kandy?->parentId, 'published_at' => now()->subHours(2)]);
    $this->fit = fallbackAd('cars', 'Honda Fit', ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_fit', 'fuel' => 'hybrid', 'year_made' => 2014], ['price_minor' => null, 'seller_kind' => 'trader', 'district_id' => $colombo?->id, 'province_id' => $colombo?->parentId, 'published_at' => now()->subHours(3)]);
    $this->house = fallbackAd('houses-rent', 'House in Kandy', [], ['ad_type' => AdType::Rent, 'price_minor' => 8_000_000, 'district_id' => $kandy?->id, 'province_id' => $kandy?->parentId, 'published_at' => now()->subHours(4)]);
    $this->held = fallbackAd('cars', 'Toyota Prius', ['vehicle_brand' => 'toyota'], ['held_at' => now()]);
    app(RebuildIndex::class)->run();
});

it('browses as the engine does when the engine is down: the same ads, categories, places and counts', function (string $query): void {
    $engine = shown(searchData($query));
    expect(searchData($query)['limited'])->toBeFalse();

    fallbackEngine()->down = true;
    Cache::forget(FallbackEngine::DOWN);
    $database = searchData($query);

    expect($database['limited'])->toBeTrue()
        ->and(shown($database))->toEqual($engine);
})->with([
    'all ads' => [''],
    'a category' => ['category=cars'],
    'a top category in a district' => ['category=vehicles&place=colombo'],
    'a brand, with its models counted' => ['category=cars&vehicle_brand=toyota'],
    'two fuels' => ['category=cars&fuel=petrol,hybrid'],
    'a year range' => ['category=cars&year_made_min=2013'],
    'a yes' => ['category=cars&exchange=1'],
    'a price range' => ['category=cars&price_min=550000'],
    'an ad type' => ['ad_type=rent'],
    'a seller' => ['category=cars&seller=trader'],
    'by price, no price last' => ['category=cars&sort=price_asc'],
    'dearest first' => ['category=cars&sort=price_desc'],
]);

it('matches words in titles as written, in any script, and keeps the newest first', function (): void {
    if (DB::getDriverName() === 'mysql') {
        // InnoDB's full-text index sees only committed rows, and each test runs in a transaction
        // that is rolled back. Checked by hand on MySQL 8.4 with committed rows (1 Dec 2026).
        $this->markTestSkipped('MySQL full-text search does not see uncommitted rows.');
    }
    fallbackEngine()->down = true;

    expect(array_column(searchData('q=toyota')['ads'], 'id'))->toBe([$this->aqua->public_id])
        ->and(array_column(searchData('q='.urlencode('ටොයොටා'))['ads'], 'id'))->toBe([$this->axio->public_id])
        ->and(array_column(searchData('q=hybrid')['ads'], 'id'))->toBe([$this->aqua->public_id])
        // Neither romanised key nor synonyms: "wahana" finds no title.
        ->and(searchData('q=wahana'))->toMatchArray(['total' => 0, 'limited' => true, 'corrected' => null, 'hint' => null]);
});

it('stops asking a dead engine for a while, then asks again', function (): void {
    Log::spy();
    fallbackEngine()->down = true;

    expect(searchData('category=cars')['limited'])->toBeTrue()
        ->and(Cache::has(FallbackEngine::DOWN))->toBeTrue();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, 'searching the database for 30 s'));

    // Back, but not asked until the 30 seconds have passed.
    fallbackEngine()->down = false;
    expect(searchData('category=cars')['limited'])->toBeTrue();
    $this->travel(31)->seconds();
    expect(searchData('category=cars')['limited'])->toBeFalse();
});

it('serves browsing from the database when search is switched off', function (): void {
    config(['search.engine' => 'null']);

    $data = searchData('category=cars&place=colombo');
    expect($data['limited'])->toBeTrue()
        ->and(array_column($data['ads'], 'id'))->toBe([$this->aqua->public_id, $this->fit->public_id]);
});

it('finds similar ads from the database, but keeps the sitemap counts to the engine', function (): void {
    fallbackEngine()->down = true;

    expect(array_column($this->getJson("/api/v1/ads/{$this->aqua->public_id}/similar")->assertOk()->json('data'), 'id'))
        ->toContain($this->axio->public_id);
    $this->getJson('/api/v1/sitemap/pages')->assertStatus(503);
});

it('answers 503 as before when the fallback is off', function (): void {
    config(['search.fallback.enabled' => false]);
    fallbackEngine()->down = true;

    $this->getJson('/api/v1/search?category=cars')->assertStatus(503)->assertJsonPath('error.code', 'search_unavailable');
});

it('reads SEARCH_ENGINE=null as search off, so searches come from the database', function (): void {
    // env() turns the word "null" into no value; the config must still say "null" (found 9 Dec 2026).
    $before = $_SERVER['SEARCH_ENGINE'] ?? null;
    $_SERVER['SEARCH_ENGINE'] = $_ENV['SEARCH_ENGINE'] = 'null';
    try {
        $config = require config_path('search.php');
    } finally {
        $_SERVER['SEARCH_ENGINE'] = $_ENV['SEARCH_ENGINE'] = $before;
    }

    expect($config['engine'])->toBe('null');
});
