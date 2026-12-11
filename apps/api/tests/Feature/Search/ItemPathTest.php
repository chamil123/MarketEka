<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\ItemFields;
use App\Modules\Search\Actions\RebuildIndex;

/**
 * A results page's item path (K-3-14): /ads/kandy/cars/toyota/toyota_axio is the search with
 * the category's item fields (brand, then model) chosen.
 */
beforeEach(function (): void {
    $live = ['status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60)];
    $this->axio = Listing::factory()->in('cars')->create(['title' => 'Axio', 'attribute_values' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio'], ...$live]);
    $this->premio = Listing::factory()->in('cars')->create(['title' => 'Premio', 'attribute_values' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_premio'], ...$live]);
    $this->fit = Listing::factory()->in('cars')->create(['title' => 'Fit', 'attribute_values' => ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_fit'], ...$live]);
    app(RebuildIndex::class)->run();
});

it('reads the item fields from the form: a choice and the choice that depends on it', function (): void {
    $forms = app(AttributeRules::class);

    expect(ItemFields::of($forms->form('cars')))->toBe(['vehicle_brand', 'vehicle_model'])
        ->and(ItemFields::of($forms->form('houses-rent')))->toBe([])
        ->and(ItemFields::of(null))->toBe([]);
});

it('searches the brand, or the brand and model, of the path, and says which fields the path holds', function (): void {
    $brand = $this->getJson('/api/v1/search?category=cars&item=toyota')->assertOk()->json('data');
    expect(array_column($brand['ads'], 'id'))->toEqualCanonicalizing([$this->axio->public_id, $this->premio->public_id])
        ->and($brand['path_fields'])->toBe(['vehicle_brand', 'vehicle_model'])
        ->and(collect(collect($brand['filters'])->firstWhere('key', 'vehicle_brand')['options'])->firstWhere('selected', true)['value'])->toBe('toyota');

    expect($this->getJson('/api/v1/search?category=cars&item=toyota,toyota_axio')->assertOk()->json('data.ads.*.id'))->toBe([$this->axio->public_id])
        // The same as the filters.
        ->and($this->getJson('/api/v1/search?category=cars&vehicle_brand=toyota&vehicle_model=toyota_axio')->json('data.ads.*.id'))->toBe([$this->axio->public_id])
        ->and($this->getJson('/api/v1/search')->json('data.path_fields'))->toBe([])
        ->and($this->getJson('/api/v1/search?category=houses-rent')->json('data.path_fields'))->toBe([]);
});

it('does not know a path that names no choice, a model of another brand, or too much', function (string $query): void {
    $this->getJson("/api/v1/search?{$query}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
})->with([
    'no such brand' => 'category=cars&item=lamborghini',
    'another brand\'s model' => 'category=cars&item=toyota,honda_fit',
    'three parts' => 'category=cars&item=toyota,toyota_axio,x',
    'no category' => 'item=toyota',
    'a category that names no item' => 'category=houses-rent&item=toyota',
]);
