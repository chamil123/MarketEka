<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;

/**
 * Radius search (K-5-14, SRC-08): with a town chosen, a buyer may add the towns within 5, 10, 25
 * or 50 km of it. Ads are placed by town, so the distance is between towns' centres, from the
 * places data. From Maharagama: Nugegoda is about 3 km away, Moratuwa and Homagama 7 to 9 km,
 * Peradeniya about 88 km.
 */
function radiusAd(string $town): Listing
{
    $places = app(Places::class);
    $city = $places->bySlug($town);
    $district = $places->find($city->parentId ?? 0);

    return Listing::factory()->in('cars')->create([
        'title' => "Car in {$town}", 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
        'province_id' => $district?->parentId, 'district_id' => $district?->id, 'city_id' => $city?->id,
    ]);
}

/** @return list<string> the towns of the ads found, sorted */
function townsFound(string $address): array
{
    $titles = array_column(test()->getJson("/api/v1/search?{$address}")->assertOk()->json('data.ads'), 'title');
    sort($titles);

    return array_map(static fn (string $title): string => substr($title, strlen('Car in ')), $titles);
}

beforeEach(function (): void {
    foreach (['maharagama', 'nugegoda', 'moratuwa', 'homagama', 'peradeniya'] as $town) {
        radiusAd($town);
    }
    app(RebuildIndex::class)->run();
});

it('knows the towns within a distance of a town, the town first and then the nearest', function (): void {
    $places = app(Places::class);
    $id = fn (string $slug): int => $places->bySlug($slug)->id ?? 0;

    $five = $places->townsWithin($id('maharagama'), 5);
    expect($five[0])->toBe($id('maharagama'))
        ->and($five)->toContain($id('nugegoda'))
        ->and($five)->not->toContain($id('moratuwa'))->not->toContain($id('homagama'));

    $ten = $places->townsWithin($id('maharagama'), 10);
    expect($ten)->toContain($id('nugegoda'))->toContain($id('moratuwa'))->toContain($id('homagama'))
        ->and($ten)->not->toContain($id('peradeniya'))
        ->and(array_search($id('nugegoda'), $ten, true))->toBeLessThan(array_search($id('homagama'), $ten, true));

    // A district is not a town: only itself. So is a town with no distance.
    $colombo = $places->district('colombo')->id ?? 0;
    expect($places->townsWithin($colombo, 10))->toBe([$colombo])
        ->and($places->townsWithin($id('maharagama'), 0))->toBe([$id('maharagama')]);
});

it('finds the ads of the towns within the distance chosen around a town', function (): void {
    expect(townsFound('place=maharagama'))->toBe(['maharagama'])
        ->and(townsFound('place=maharagama&radius=5'))->toBe(['maharagama', 'nugegoda'])
        ->and(townsFound('place=maharagama&radius=10'))->toBe(['homagama', 'maharagama', 'moratuwa', 'nugegoda'])
        ->and(townsFound('place=maharagama&radius=50&category=cars'))->not->toContain('peradeniya');
});

it('says which distances can be chosen, and ignores one that is not a choice or a place that is not a town', function (): void {
    $this->getJson('/api/v1/search?place=maharagama&radius=10')->assertOk()
        ->assertJsonPath('data.radius', ['km' => 10, 'choices' => [5, 10, 25, 50]]);
    $this->getJson('/api/v1/search?place=maharagama&radius=7')->assertOk()
        ->assertJsonPath('data.radius.km', null)->assertJsonPath('data.total', 1);
    // A district has no distance around it: all its ads, and no choices.
    $this->getJson('/api/v1/search?place=colombo&radius=10')->assertOk()
        ->assertJsonPath('data.radius', ['km' => null, 'choices' => []])->assertJsonPath('data.total', 4);
    $this->getJson('/api/v1/search?radius=10')->assertOk()->assertJsonPath('data.radius.choices', [])->assertJsonPath('data.total', 5);
    $this->getJson('/api/v1/search?place=maharagama&radius=abc')->assertStatus(422);

    config(['search.radius.choices' => [3]]);
    $this->getJson('/api/v1/search?place=maharagama&radius=3')->assertOk()->assertJsonPath('data.radius', ['km' => 3, 'choices' => [3]]);
});

it('works through the search contract too, with the other filters', function (): void {
    $maharagama = app(Places::class)->bySlug('maharagama')->id ?? 0;
    $found = app(ListingSearch::class)->search(new SearchQuery(text: 'car', placeId: $maharagama, radiusKm: 10));

    expect($found->total)->toBe(4);
});
