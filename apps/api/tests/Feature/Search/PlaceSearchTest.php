<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\Facet;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use Illuminate\Support\Facades\DB;

/**
 * Search by place (K-3-07, SRC-04): one slug names a province, district or town, and the answer
 * counts the places one level down.
 */
function adInTown(string $category, string $town): Listing
{
    $places = app(Places::class);
    $city = $places->bySlug($town);
    $district = $places->find($city->parentId ?? 0);

    return Listing::factory()->in($category)->create([
        'title' => "Ad in {$town}", 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
        'province_id' => $district?->parentId, 'district_id' => $district?->id, 'city_id' => $city?->id,
    ]);
}

beforeEach(function (): void {
    $this->nugegoda = [adInTown('cars', 'nugegoda'), adInTown('houses-rent', 'nugegoda')];
    $this->angulana = adInTown('cars', 'angulana');
    $this->kandy = adInTown('cars', 'kandy-city');
    app(RebuildIndex::class)->run();
});

it('finds a place of any level by its slug, and several active places at once', function (): void {
    $places = app(Places::class);

    expect($places->bySlug('western-province')?->level)->toBe(LocationLevel::Province)
        ->and($places->bySlug('colombo')?->level)->toBe(LocationLevel::District)
        ->and($places->bySlug('kandy-city')?->names)->toBe(['en' => 'Kandy', 'si' => 'මහනුවර', 'ta' => 'கண்டி'])
        ->and($places->bySlug('atlantis'))->toBeNull();

    $colombo = $places->bySlug('colombo');
    $nugegoda = $places->bySlug('nugegoda');
    DB::table('locations')->where('slug', 'angulana')->update(['status' => 'retired']);

    expect(array_keys($places->findActive([$colombo->id ?? 0, $nugegoda->id ?? 0, $this->angulana->city_id, 9_999_999])))
        ->toEqualCanonicalizing([$colombo?->id, $nugegoda?->id])
        ->and($places->findActive([]))->toBe([])
        ->and($places->bySlug('angulana'))->toBeNull();
});

it('counts the districts while no place is chosen', function (): void {
    $data = $this->getJson('/api/v1/search')->assertOk()->json('data');

    expect($data['place'])->toBeNull()
        ->and($data['places'])->toBe([
            ['slug' => 'colombo', 'name' => 'Colombo', 'count' => 3],
            ['slug' => 'kandy', 'name' => 'Kandy', 'count' => 1],
        ]);
});

it('narrows to a province and counts its districts', function (): void {
    $data = $this->getJson('/api/v1/search?place=western-province')->assertOk()->json('data');

    expect($data['total'])->toBe(3)
        ->and($data['place'])->toBe(['slug' => 'western-province', 'name' => 'Western', 'level' => 'province', 'path' => []])
        ->and($data['places'])->toBe([['slug' => 'colombo', 'name' => 'Colombo', 'count' => 3]]);
});

it('narrows to a district and counts its towns, in the reader\'s language', function (): void {
    $data = $this->getJson('/api/v1/search?place=colombo', ['X-Locale' => 'ta'])->assertOk()->json('data');

    expect($data['total'])->toBe(3)
        ->and($data['place'])->toBe(['slug' => 'colombo', 'name' => 'கொழும்பு', 'level' => 'district', 'path' => [['slug' => 'western-province', 'name' => 'மேல்']]])
        ->and($data['places'])->toBe([
            ['slug' => 'nugegoda', 'name' => 'நுகேகொட', 'count' => 2],
            ['slug' => 'angulana', 'name' => 'அங்குலானா', 'count' => 1],
        ]);
});

it('narrows to a town, with the places above it and none below', function (): void {
    $data = $this->getJson('/api/v1/search?place=nugegoda', ['X-Locale' => 'si'])->assertOk()->json('data');

    expect(array_column($data['ads'], 'id'))->toEqualCanonicalizing(array_map(static fn (Listing $ad): string => $ad->public_id, $this->nugegoda))
        ->and($data['place'])->toBe([
            'slug' => 'nugegoda', 'name' => 'නුගේගොඩ', 'level' => 'city',
            'path' => [['slug' => 'western-province', 'name' => 'බස්නාහිර'], ['slug' => 'colombo', 'name' => 'කොළඹ']],
        ])
        ->and($data['places'])->toBe([]);
});

it('combines a place with a category, each counting within the other', function (): void {
    $data = $this->getJson('/api/v1/search?place=colombo&category=cars')->assertOk()->json('data');

    expect(array_column($data['ads'], 'id'))->toEqualCanonicalizing([$this->nugegoda[0]->public_id, $this->angulana->public_id])
        ->and($data['category']['slug'])->toBe('cars')
        ->and($data['place']['slug'])->toBe('colombo')
        ->and($data['places'])->toBe([
            ['slug' => 'angulana', 'name' => 'Angulana', 'count' => 1],
            ['slug' => 'nugegoda', 'name' => 'Nugegoda', 'count' => 1],
        ]);

    $vehicles = $this->getJson('/api/v1/search?place=nugegoda')->assertOk()->json('data.categories');
    expect(collect($vehicles)->pluck('count', 'slug')->all())->toEqual(['vehicles' => 1, 'property' => 1]);
});

it('leaves a retired place out of the counts and answers not_found for it', function (): void {
    DB::table('locations')->where('slug', 'angulana')->update(['status' => 'retired']);

    expect($this->getJson('/api/v1/search?place=colombo')->assertOk()->json('data.places'))->toBe([['slug' => 'nugegoda', 'name' => 'Nugegoda', 'count' => 2]]);
    $this->getJson('/api/v1/search?place=angulana')->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('counts by place through the search interface', function (): void {
    $colombo = app(Places::class)->bySlug('colombo');

    $result = app(ListingSearch::class)->search(new SearchQuery(placeId: $colombo?->id, facets: true));
    expect($result->facet(Facet::PLACE, false)?->counts)->toEqual([$this->nugegoda[0]->city_id => 2, $this->angulana->city_id => 1])
        // Without asking for counts, none.
        ->and(app(ListingSearch::class)->search(new SearchQuery(placeId: $colombo?->id))->facets)->toBe([]);
});
