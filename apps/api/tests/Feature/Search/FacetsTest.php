<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\Facet;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Contracts\SearchResult;
use App\Modules\Search\Engine\EngineQuery;
use App\Modules\Search\Engine\MeilisearchEngine;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Facets with counts (K-3-06, SRC-03) through the search interface, over the in-memory engine.
 * The filters come from the category's form (`AttributeRules::filters()`), as on a results page.
 */
function facetAd(string $category, array $values, array $state = []): Listing
{
    return Listing::factory()->in($category)->create([
        'title' => 'Car', 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
        'attribute_values' => $values, ...$state,
    ]);
}

/** A search of cars with the filters of a results page's address. */
function carSearch(array $address = [], array $with = []): SearchResult
{
    $form = app(AttributeRules::class)->form('cars');

    return app(ListingSearch::class)->search(new SearchQuery(...[
        'categoryId' => $form?->categoryId,
        'filters' => $form === null ? [] : app(AttributeRules::class)->filters($form, $address),
        'facets' => true,
        ...$with,
    ]));
}

beforeEach(function (): void {
    $this->aqua = facetAd('cars', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_aqua', 'fuel' => 'hybrid', 'year_made' => 2016, 'exchange' => true, 'condition' => 'used'], ['price_minor' => 650_000_000]);
    $this->axio = facetAd('cars', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'fuel' => 'petrol', 'year_made' => 2012, 'exchange' => false, 'condition' => 'used'], ['price_minor' => 500_000_000]);
    $this->fit = facetAd('cars', ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_fit', 'fuel' => 'hybrid', 'year_made' => 2014, 'condition' => 'reconditioned'], ['price_minor' => 600_000_000, 'seller_kind' => 'trader']);
    $this->wanted = facetAd('cars', ['vehicle_brand' => 'honda', 'fuel' => 'petrol'], ['ad_type' => AdType::Wanted, 'price_minor' => null]);
    $this->house = facetAd('houses-rent', [], ['ad_type' => AdType::Rent, 'price_minor' => 8_000_000]);
    app(RebuildIndex::class)->run();
});

it('counts the ads found by each value of the category\'s filterable fields', function (): void {
    $result = carSearch();

    expect($result->total)->toBe(4)
        ->and($result->facet('fuel')?->counts)->toEqual(['hybrid' => 2, 'petrol' => 2])
        ->and($result->facet('vehicle_brand')?->counts)->toEqual(['toyota' => 2, 'honda' => 2])
        ->and($result->facet('condition')?->counts)->toEqual(['used' => 2, 'reconditioned' => 1])
        // A yes/no field counts its yes and its no; an ad without the field counts in neither.
        ->and($result->facet('exchange')?->counts)->toEqual(['true' => 1, 'false' => 1])
        ->and($result->facet(Facet::AD_TYPE, false)?->counts)->toEqual(['sell' => 3, 'wanted' => 1])
        ->and($result->facet(Facet::SELLER_KIND, false)?->counts)->toEqual(['private' => 3, 'trader' => 1])
        // Numbers and text are not counted; models are not, until a brand is chosen.
        ->and($result->facet('year_made'))->toBeNull()
        ->and($result->facet('vehicle_model'))->toBeNull();
});

it('gives no counts unless asked, and none of a form without a category', function (): void {
    expect(app(ListingSearch::class)->search(new SearchQuery(''))->facets)->toBe([]);

    $all = app(ListingSearch::class)->search(new SearchQuery('', facets: true));
    $vehicles = app(Categories::class)->posting('cars')?->topCategoryId;
    $property = app(Categories::class)->posting('houses-rent')?->topCategoryId;

    expect($all->total)->toBe(5)
        ->and($all->facet('fuel'))->toBeNull()
        // Without a category, the top categories are counted.
        ->and($all->facet(Facet::CATEGORY, false)?->counts)->toEqual([$vehicles => 4, $property => 1])
        ->and($all->facet(Facet::AD_TYPE, false)?->counts)->toEqual(['sell' => 3, 'wanted' => 1, 'rent' => 1]);
});

it('counts a filter the buyer chooses in without that filter, and the others with it', function (): void {
    $result = carSearch(['fuel' => 'hybrid']);

    expect($result->publicIds)->toBe([$this->aqua->public_id, $this->fit->public_id])
        // Petrol still shows what choosing it would add.
        ->and($result->facet('fuel')?->counts)->toEqual(['hybrid' => 2, 'petrol' => 2])
        // The other filters count the hybrids only.
        ->and($result->facet('vehicle_brand')?->counts)->toEqual(['toyota' => 1, 'honda' => 1])
        ->and($result->facet(Facet::AD_TYPE, false)?->counts)->toEqual(['sell' => 2]);

    $both = carSearch(['fuel' => 'hybrid', 'vehicle_brand' => 'toyota']);
    expect($both->publicIds)->toBe([$this->aqua->public_id])
        ->and($both->facet('fuel')?->counts)->toEqual(['hybrid' => 1, 'petrol' => 1]) // of the Toyotas
        ->and($both->facet('vehicle_brand')?->counts)->toEqual(['toyota' => 1, 'honda' => 1]) // of the hybrids
        // Models are counted once a brand is chosen: the chosen brand's, with the other filters.
        ->and($both->facet('vehicle_model')?->counts)->toEqual(['toyota_aqua' => 1]);

    // Several values of one filter: any of them.
    expect(carSearch(['fuel' => 'hybrid,petrol'])->total)->toBe(4);
});

it('narrows by a number\'s range, a yes, the kind of ad, the seller and the price', function (): void {
    expect(carSearch(['year_made_min' => '2014'])->publicIds)->toBe([$this->aqua->public_id, $this->fit->public_id])
        ->and(carSearch(['year_made_min' => '2013', 'year_made_max' => '2015'])->publicIds)->toBe([$this->fit->public_id])
        ->and(carSearch(['exchange' => '1'])->publicIds)->toBe([$this->aqua->public_id])
        ->and(carSearch(with: ['adType' => AdType::Wanted])->publicIds)->toBe([$this->wanted->public_id])
        ->and(carSearch(with: ['sellerKind' => 'trader'])->publicIds)->toBe([$this->fit->public_id])
        // Whole rupees; an ad without a price is outside any price range.
        ->and(carSearch(with: ['priceMin' => 5_500_000])->publicIds)->toBe([$this->aqua->public_id, $this->fit->public_id])
        ->and(carSearch(with: ['priceMin' => 5_500_000, 'priceMax' => 6_000_000])->publicIds)->toBe([$this->fit->public_id]);

    // The kind of ad is counted without itself, the fields with it.
    $wanted = carSearch(with: ['adType' => AdType::Wanted]);
    expect($wanted->facet(Facet::AD_TYPE, false)?->counts)->toEqual(['sell' => 3, 'wanted' => 1])
        ->and($wanted->facet('fuel')?->counts)->toEqual(['petrol' => 1]);
});

it('needs every chosen value of a multi-select field, and counts it with its own filter', function (): void {
    $features = array_slice(array_column(app(AttributeRules::class)->form('cars')?->field('vehicle_features')->options ?? [], 'value'), 0, 2);
    expect($features)->toHaveCount(2);
    [$first, $second] = $features;

    $this->aqua->update(['attribute_values' => [...$this->aqua->attribute_values, 'vehicle_features' => [$first, $second]]]);
    $this->axio->update(['attribute_values' => [...$this->axio->attribute_values, 'vehicle_features' => [$first]]]);
    app(RebuildIndex::class)->run();

    expect(carSearch()->facet('vehicle_features')?->counts)->toEqual([$first => 2, $second => 1])
        ->and(carSearch(['vehicle_features' => $first])->total)->toBe(2);

    $both = carSearch(['vehicle_features' => "{$first},{$second}"]);
    expect($both->publicIds)->toBe([$this->aqua->public_id])
        ->and($both->facet('vehicle_features')?->counts)->toEqual([$first => 1, $second => 1]);
});

it('ignores a filter on a field the form does not filter by', function (): void {
    // "trim" is a text field and "chassis_no" is private: neither can narrow or be counted.
    $result = carSearch(['trim' => 'G grade', 'chassis_no' => 'X']);

    expect($result->total)->toBe(4)
        ->and($result->facet('trim'))->toBeNull()
        ->and($result->facet('chassis_no'))->toBeNull();
});

it('asks Meilisearch for every query in one request and reads its counts', function (): void {
    Http::fake(['search.test/multi-search' => Http::response(['results' => [
        ['hits' => [['public_id' => 'A1']], 'estimatedTotalHits' => 1, 'processingTimeMs' => 2, 'facetDistribution' => ['attr.vehicle_brand' => ['toyota' => 1], 'attr.exchange' => ['true' => 1]]],
        ['hits' => [], 'estimatedTotalHits' => 4, 'facetDistribution' => ['attr.fuel' => ['hybrid' => 2, 'petrol' => 2]], 'facetStats' => ['attr.year_made' => ['min' => 2012, 'max' => 2016.5]]],
    ]])]);

    $answers = (new MeilisearchEngine('http://search.test', 'secret'))->searchMany('ads', [
        new EngineQuery('toyota', [['attr.fuel', 'in', ['hybrid']]], limit: 20, fields: ['public_id'], facets: ['attr.vehicle_brand', 'attr.exchange']),
        new EngineQuery('toyota', limit: 0, fields: ['id'], facets: ['attr.fuel']),
    ]);

    expect($answers)->toHaveCount(2)
        ->and($answers[0]->facets)->toBe(['attr.vehicle_brand' => ['toyota' => 1], 'attr.exchange' => ['true' => 1]])
        ->and($answers[1]->total)->toBe(4)
        ->and($answers[1]->facets)->toBe(['attr.fuel' => ['hybrid' => 2, 'petrol' => 2]])
        ->and($answers[1]->stats)->toBe(['attr.year_made' => ['min' => 2012, 'max' => 2016.5]]);

    Http::assertSent(static function (Request $request): bool {
        $queries = $request->data()['queries'] ?? [];

        return $request->url() === 'http://search.test/multi-search'
            && $request->hasHeader('Authorization', 'Bearer secret')
            && $queries[0] === ['indexUid' => 'ads', 'q' => 'toyota', 'filter' => ['attr.fuel IN ["hybrid"]'], 'limit' => 20, 'offset' => 0, 'attributesToRetrieve' => ['public_id'], 'facets' => ['attr.vehicle_brand', 'attr.exchange']]
            && $queries[1] === ['indexUid' => 'ads', 'q' => 'toyota', 'limit' => 0, 'offset' => 0, 'attributesToRetrieve' => ['id'], 'facets' => ['attr.fuel']];
    });
});
