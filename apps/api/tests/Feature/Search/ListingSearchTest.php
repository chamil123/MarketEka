<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Shared\I18n\Script;

/**
 * The search interface (K-3-01) over the in-memory engine: the query in its romanised key
 * (K-3-03), filters by category with the ones below it, by place at its level, by ad type.
 * Typo tolerance and relevance are the real engine's: MeilisearchEngineTest.
 */
function adIn(string $category, string $title, array $state = []): Listing
{
    return Listing::factory()->in($category)->create(['title' => $title, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60), ...$state]);
}

function searchFor(SearchQuery $query): array
{
    return app(ListingSearch::class)->search($query)->publicIds;
}

it('finds an ad in any script through the romanised key', function (): void {
    $car = adIn('cars', 'Lassana Toyota Aqua for sale');
    $other = adIn('cars', 'Honda Fit 2014', ['attribute_values' => []]);
    app(RebuildIndex::class)->run();

    // ලස්සන ("beautiful") typed in Sinhala finds the romanised title.
    $result = app(ListingSearch::class)->search(new SearchQuery('ලස්සන'));
    expect($result->publicIds)->toBe([$car->public_id])
        ->and($result->total)->toBe(1)
        ->and($result->script)->toBe(Script::Sinhala)
        ->and(searchFor(new SearchQuery('lasana toyo')))->toBe([$car->public_id])
        ->and(searchFor(new SearchQuery('THOYOTA')))->toBe([$car->public_id])
        // වාහන ("vehicles") is the category's Sinhala name: both cars.
        ->and(searchFor(new SearchQuery('වාහන')))->toBe([$car->public_id, $other->public_id])
        ->and(searchFor(new SearchQuery('wahana')))->toBe([$car->public_id, $other->public_id]);
});

it('finds an ad by its category and town names in the other languages', function (): void {
    $colombo = app(Places::class)->district('colombo');
    $car = adIn('cars', 'Toyota Axio 2017', ['district_id' => $colombo?->id]);
    app(RebuildIndex::class)->run();

    foreach ([...array_values(app(Categories::class)->posting('cars')->path[1] ?? []), ...array_values($colombo->names ?? [])] as $name) {
        expect(searchFor(new SearchQuery($name)))->toBe([$car->public_id]);
    }
});

it('filters by category with the ones below it, by place at its level, and by ad type', function (): void {
    $colombo = app(Places::class)->district('colombo');
    $angulana = app(Places::class)->cityIn($colombo->id ?? 0, 'angulana');
    $place = ['province_id' => $colombo?->parentId, 'district_id' => $colombo?->id];
    $car = adIn('cars', 'Toyota Axio', [...$place, 'city_id' => $angulana?->id]);
    $house = adIn('houses-rent', 'House for rent', [...$place, 'ad_type' => AdType::Rent]);
    $elsewhere = adIn('cars', 'Nissan Leaf');
    app(RebuildIndex::class)->run();

    $vehicles = app(Categories::class)->posting('cars')->topCategoryId ?? 0;
    expect(searchFor(new SearchQuery(categoryId: $vehicles)))->toBe([$car->public_id, $elsewhere->public_id])
        ->and(searchFor(new SearchQuery(placeId: $colombo?->id)))->toBe([$car->public_id, $house->public_id])
        ->and(searchFor(new SearchQuery(placeId: $angulana?->id)))->toBe([$car->public_id])
        ->and(searchFor(new SearchQuery(placeId: $colombo?->parentId)))->toBe([$car->public_id, $house->public_id])
        ->and(searchFor(new SearchQuery(adType: AdType::Rent)))->toBe([$house->public_id])
        ->and(searchFor(new SearchQuery(placeId: 9_999_999)))->toBe([]);
});

it('pages through the results', function (): void {
    $ads = array_map(static fn (int $i): Listing => adIn('cars', "Toyota car {$i}"), range(1, 5));
    app(RebuildIndex::class)->run();

    $second = app(ListingSearch::class)->search(new SearchQuery('toyota', page: 2, perPage: 2));
    expect($second->publicIds)->toBe([$ads[2]->public_id, $ads[3]->public_id])
        ->and($second->total)->toBe(5)
        ->and($second->page)->toBe(2);
});
