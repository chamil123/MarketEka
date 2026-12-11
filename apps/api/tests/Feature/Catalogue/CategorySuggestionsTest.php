<?php

declare(strict_types=1);

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Models\Category;
use Illuminate\Testing\TestResponse;

/**
 * "What are you posting?" (K-2-02, 09 §5.5): a word suggests where to post, and the brand and
 * model it names. Read from the data: no category is special-cased in code.
 */
function suggest(string $q, string $locale = 'en'): TestResponse
{
    return test()->getJson('/api/v1/categories/suggest?q='.urlencode($q), ['X-Locale' => $locale]);
}

it('finds a model, with its brand, in the category it belongs to', function (): void {
    suggest('axio')->assertOk()->assertJsonPath('data.0', [
        'category' => 'cars',
        'path' => ['Vehicles', 'Cars'],
        'presets' => [
            ['key' => 'vehicle_brand', 'value' => 'toyota', 'label' => 'Toyota'],
            ['key' => 'vehicle_model', 'value' => 'toyota_axio', 'label' => 'Axio'],
        ],
    ]);
    // A model is offered once, not in every vehicle category that lists all models.
    expect(collect(suggest('axio')->json('data'))->where('presets.1.value', 'toyota_axio'))->toHaveCount(1);
    suggest('toyota axio')->assertJsonPath('data.0.presets.1.value', 'toyota_axio');
});

it('offers a brand in each category it fits', function (): void {
    $categories = collect(suggest('toyota')->json('data'))->filter(fn (array $s): bool => count($s['presets']) === 1)->pluck('category');

    expect($categories->all())->toContain('cars', 'vans');
});

it('finds categories by name in Sinhala and Tamil, and answers in the reader\'s language', function (): void {
    suggest('ලොරි', 'si')->assertOk()->assertJsonPath('data.0.category', 'lorries')->assertJsonPath('data.0.path.0', 'වාහන');
    suggest('lap', 'ta')->assertOk()->assertJsonPath('data.0.category', 'laptops');
    suggest('CARS')->assertJsonPath('data.0', ['category' => 'cars', 'path' => ['Vehicles', 'Cars'], 'presets' => []]);
});

it('offers only categories that take ads', function (): void {
    expect(collect(suggest('vehicles')->json('data'))->pluck('category')->all())->not->toContain('vehicles'); // a group, not a leaf

    Category::query()->where('slug', 'cars')->update(['status' => 'hidden']);
    CatalogueCache::bump();
    expect(collect(suggest('axio')->json('data'))->pluck('category')->all())->not->toContain('cars');
});

it('needs two letters, and answers nothing rather than everything', function (): void {
    suggest('a')->assertOk()->assertJsonPath('data', []);
    suggest('zzqqxx')->assertOk()->assertJsonPath('data', []);
    $this->getJson('/api/v1/categories/suggest')->assertUnprocessable();
});

it('serves the catalogue from a cache store that restores no objects, as production does', function (): void {
    // The database store with serializable_classes = false (config/cache.php): cached values must
    // come back whole, not as __PHP_Incomplete_Class, on the second request.
    config(['cache.default' => 'database']);
    CatalogueCache::bump();

    foreach (['/api/v1/categories', '/api/v1/categories/cars/form', '/api/v1/locations?parent=colombo', '/api/v1/categories/suggest?q=axio'] as $url) {
        $first = $this->getJson($url)->assertOk()->json();
        expect($this->getJson($url)->assertOk()->json())->toEqual($first, $url);
    }
});
