<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Engine\ArrayEngine;
use App\Modules\Search\Engine\SearchEngine;

/**
 * GET /api/v1/search (K-3-06): the ads found and the filters to draw, generated from the chosen
 * category's form with a count beside each value.
 */
function apiAd(string $category, string $title, array $values, array $state = []): Listing
{
    return Listing::factory()->in($category)->create([
        'title' => $title, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
        'attribute_values' => $values, ...$state,
    ]);
}

beforeEach(function (): void {
    $colombo = app(Places::class)->district('colombo');
    $this->aqua = apiAd('cars', 'Toyota Aqua', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_aqua', 'fuel' => 'hybrid', 'year_made' => 2016, 'exchange' => true], ['price_minor' => 650_000_000, 'district_id' => $colombo?->id]);
    $this->axio = apiAd('cars', 'Toyota Axio', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'fuel' => 'petrol', 'year_made' => 2012], ['price_minor' => 500_000_000]);
    $this->fit = apiAd('cars', 'Honda Fit', ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_fit', 'fuel' => 'hybrid', 'year_made' => 2014], ['price_minor' => 600_000_000, 'seller_kind' => 'trader']);
    $this->house = apiAd('houses-rent', 'House in Kandy', [], ['ad_type' => AdType::Rent, 'price_minor' => 8_000_000]);
    app(RebuildIndex::class)->run();
});

it('finds ads by words in any script and lists the top categories to narrow to', function (): void {
    $data = $this->getJson('/api/v1/search?q='.urlencode('ටොයොටා'), ['X-Locale' => 'si'])->assertOk()->json('data');

    expect(array_column($data['ads'], 'id'))->toBe([$this->aqua->public_id, $this->axio->public_id])
        ->and($data)->toMatchArray(['total' => 2, 'page' => 1, 'per_page' => 20, 'last_page' => 1, 'script' => 'sinh', 'category' => null])
        ->and($data['categories'])->toBe([['slug' => 'vehicles', 'name' => 'වාහන', 'count' => 2, 'icon' => 'car']])
        // Without a category there are no fields to filter by: the price only (one kind of ad, one kind of seller).
        ->and(array_column($data['filters'], 'key'))->toBe(['price']);
});

it('generates a category\'s filters from its form, with counts, in the reader\'s language', function (): void {
    $data = $this->getJson('/api/v1/search?category=cars', ['X-Locale' => 'ta'])->assertOk()->json('data');
    $filters = collect($data['filters'])->keyBy('key');

    expect($data['total'])->toBe(3)
        ->and($data['category'])->toBe(['slug' => 'cars', 'name' => 'கார்கள்', 'path' => ['வாகனங்கள்', 'கார்கள்'], 'trail' => [['slug' => 'vehicles', 'name' => 'வாகனங்கள்'], ['slug' => 'cars', 'name' => 'கார்கள்']]])
        ->and($data['categories'])->toBe([]) // nothing below cars
        // In the order of the form, between the fixed ones; nothing is drawn for a filter no ad has a value of.
        ->and($filters->keys()->all())->toBe(['price', 'vehicle_brand', 'year_made', 'year_registered', 'mileage_km', 'fuel', 'engine_cc', 'previous_owners', 'exchange', 'seller'])
        ->and($filters['vehicle_brand'])->toMatchArray(['label' => 'வர்த்தக நாமம்', 'kind' => 'options', 'multiple' => true, 'selected' => false])
        ->and(collect($filters['vehicle_brand']['options'])->pluck('count', 'value')->all())->toEqual(['toyota' => 2, 'honda' => 1])
        ->and(collect($filters['fuel']['options'])->pluck('count', 'value')->all())->toEqual(['petrol' => 1, 'hybrid' => 2])
        ->and($filters['exchange'])->toMatchArray(['kind' => 'toggle', 'count' => 1, 'selected' => false, 'options' => []])
        ->and($filters['mileage_km'])->toMatchArray(['kind' => 'range', 'units' => [['key' => 'km', 'label' => 'கி.மீ.']], 'min' => null, 'max' => null])
        ->and($filters['seller']['options'])->toBe([
            ['value' => 'private', 'label' => 'தனிநபர் விற்பனையாளர்', 'count' => 2, 'selected' => false],
            ['value' => 'trader', 'label' => 'வணிகம்', 'count' => 1, 'selected' => false],
        ]);
});

it('applies the filters of the address and marks what is chosen', function (): void {
    $data = $this->getJson('/api/v1/search?category=cars&vehicle_brand=toyota&fuel=hybrid,electric&year_made_min=2015&price_max=7000000&no_such=1&fuel_unit=x')
        ->assertOk()->json('data');
    $filters = collect($data['filters'])->keyBy('key');

    expect(array_column($data['ads'], 'id'))->toBe([$this->aqua->public_id])
        ->and($filters['price'])->toMatchArray(['selected' => true, 'min' => null, 'max' => 7_000_000])
        ->and($filters['year_made'])->toMatchArray(['selected' => true, 'min' => 2015, 'max' => null])
        ->and($filters['vehicle_brand']['options'])->toBe([['value' => 'toyota', 'label' => 'Toyota', 'count' => 1, 'selected' => true]])
        // A chosen value stays listed with no ads, so that it can be taken off.
        ->and(collect($filters['fuel']['options'])->where('selected', true)->pluck('count', 'value')->all())->toEqual(['hybrid' => 1, 'electric' => 0])
        // The models of the chosen brand appear once it is chosen.
        ->and($filters['vehicle_model'])->toMatchArray(['depends_on' => 'vehicle_brand', 'kind' => 'options'])
        ->and($filters['vehicle_model']['options'])->toBe([['value' => 'toyota_aqua', 'label' => 'Aqua', 'count' => 1, 'selected' => false]]);
});

it('gives the bounds of a range back in the unit the buyer chose (K-3-06)', function (): void {
    $big = apiAd('land-sale', 'Two acres in Kurunegala', ['land_size' => ['value' => 2, 'unit' => 'acre', 'base' => 320]]);
    apiAd('land-sale', 'Twenty perches in Gampaha', ['land_size' => ['value' => 20, 'unit' => 'perch', 'base' => 20]]);
    app(RebuildIndex::class)->run();

    $data = $this->getJson('/api/v1/search?category=land-sale&land_size_min=1&land_size_max=2.5&land_size_unit=acre')->assertOk()->json('data');
    $land = collect($data['filters'])->keyBy('key')['land_size'];

    expect(array_column($data['ads'], 'id'))->toBe([$big->public_id])
        ->and($land)->toMatchArray(['selected' => true, 'unit' => 'acre', 'min' => 1, 'max' => 2.5])
        ->and(array_column($land['units'], 'key'))->toBe(['perch', 'acre']);

    $perches = collect($this->getJson('/api/v1/search?category=land-sale&land_size_min=100')->json('data.filters'))->keyBy('key')['land_size'];
    expect($perches)->toMatchArray(['unit' => 'perch', 'min' => 100, 'max' => null]);
});

it('narrows by a category with the ones below it, a place, the kind of ad and the seller', function (): void {
    $vehicles = $this->getJson('/api/v1/search?category=vehicles')->assertOk()->json('data');
    expect($vehicles['total'])->toBe(3)
        ->and($vehicles['categories'])->toBe([['slug' => 'cars', 'name' => 'Cars', 'count' => 3, 'icon' => null]]);

    expect($this->getJson('/api/v1/search?place=colombo')->assertOk()->json('data.ads.*.id'))->toBe([$this->aqua->public_id])
        ->and($this->getJson('/api/v1/search?seller=trader')->assertOk()->json('data.ads.*.id'))->toBe([$this->fit->public_id])
        // A value that is not one is ignored, never an error.
        ->and($this->getJson('/api/v1/search?seller=nobody&ad_type=barter')->assertOk()->json('data.total'))->toBe(4);

    $rent = $this->getJson('/api/v1/search?ad_type=rent')->assertOk()->json('data');
    expect(array_column($rent['ads'], 'id'))->toBe([$this->house->public_id])
        ->and(collect($rent['filters'])->firstWhere('key', 'ad_type'))->toMatchArray(['label' => 'Kind of ad', 'selected' => true, 'multiple' => false])
        ->and(collect(collect($rent['filters'])->firstWhere('key', 'ad_type')['options'])->pluck('count', 'value')->all())->toEqual(['sell' => 3, 'rent' => 1]);
});

it('says not_found for a category or a place that does not exist', function (string $query): void {
    $this->getJson("/api/v1/search?{$query}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
})->with(['category=no-such-category', 'category=services', 'place=atlantis']);

it('refuses a price or a page that is not a number', function (): void {
    $this->getJson('/api/v1/search?price_min=cheap')->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
    $this->getJson('/api/v1/search?page=0')->assertUnprocessable();
});

it('says search_unavailable in the reader\'s language when the engine is down and the fallback is off', function (): void {
    config(['search.fallback.enabled' => false]);
    $engine = app(SearchEngine::class);
    assert($engine instanceof ArrayEngine);
    $engine->down = true;

    $this->getJson('/api/v1/search?q=toyota', ['X-Locale' => 'si'])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'search_unavailable')
        ->assertJsonPath('error.message', 'සෙවීම මේ මොහොතේ ක්‍රියා නොකරයි. කරුණාකර මොහොතකින් නැවත උත්සාහ කරන්න.');
});
