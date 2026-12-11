<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\RebuildIndex;

/**
 * Similar ads (K-3-12): the same item nearby, then anywhere, then the same brand, then a similar
 * price, then the rest of the category; never the ad itself, another category or kind of ad.
 */
function similarAd(string $title, array $values, int $rupees, ?string $district, array $state = [], string $category = 'cars'): Listing
{
    $place = $district === null ? null : app(Places::class)->bySlug($district);

    return Listing::factory()->in($category)->create([
        'title' => $title, 'attribute_values' => $values, 'price_minor' => $rupees * 100,
        'district_id' => $place?->id, 'province_id' => $place?->parentId,
        'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60), ...$state,
    ]);
}

function similarTo(Listing $ad): array
{
    return test()->getJson("/api/v1/ads/{$ad->public_id}/similar")->assertOk()->json('data.*.id');
}

beforeEach(function (): void {
    $axio = ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio'];
    $this->ad = similarAd('Toyota Axio 2017', $axio, 5_000_000, 'kandy');
    $this->axioKandy = similarAd('Axio in Kandy', $axio, 9_000_000, 'kandy');
    $this->axioColombo = similarAd('Axio in Colombo', $axio, 9_000_000, 'colombo');
    $this->premio = similarAd('Toyota Premio', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_premio'], 9_000_000, 'colombo');
    $this->fitSamePrice = similarAd('Honda Fit', ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_fit'], 5_500_000, 'colombo');
    $this->civicDear = similarAd('Honda Civic', ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_civic'], 15_000_000, 'colombo');
    // Never similar: another kind of ad, another category, an ad not on the site.
    similarAd('Wanted: an Axio', $axio, 5_000_000, 'kandy', ['ad_type' => AdType::Wanted]);
    $this->hiace = similarAd('Toyota HiAce', [], 5_000_000, 'kandy', category: 'vans');
    similarAd('Paused Axio', $axio, 5_000_000, 'kandy', ['status' => ListingStatus::Paused]);
    app(RebuildIndex::class)->run();
});

it('finds the same item nearby first, then anywhere, the same brand, a similar price, the category', function (): void {
    expect(similarTo($this->ad))->toBe([
        $this->axioKandy->public_id,
        $this->axioColombo->public_id,
        $this->premio->public_id,
        $this->fitSamePrice->public_id,
        $this->civicDear->public_id,
    ]);
});

it('gives cards, at most six', function (): void {
    foreach (range(1, 6) as $i) {
        similarAd("Another Axio {$i}", ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio'], 5_000_000, 'kandy');
    }
    app(RebuildIndex::class)->run();

    $cards = $this->getJson("/api/v1/ads/{$this->ad->public_id}/similar", ['X-Locale' => 'si'])->assertOk()->json('data');
    expect($cards)->toHaveCount(6)
        ->and($cards[0])->toHaveKeys(['id', 'slug', 'title', 'price', 'place', 'facts', 'photo', 'published_at'])
        ->and(array_column($cards, 'id'))->not->toContain($this->ad->public_id);
});

it('points a sold ad\'s page to live ads, also once it is gone, and knows nothing of an ad not shown', function (): void {
    $this->ad->update(['status' => ListingStatus::Sold, 'sold_at' => now()->subDays(3)]);
    expect(similarTo($this->ad)[0])->toBe($this->axioKandy->public_id);

    // Gone for good (410 for its page), its page still offers live ads (K-3-17, 12 §3.6).
    $this->ad->update(['sold_at' => now()->subDays(40)]);
    expect(similarTo($this->ad)[0])->toBe($this->axioKandy->public_id);

    // Never on the site (paused, in review): as if it did not exist.
    $this->ad->update(['status' => ListingStatus::Paused]);
    $this->getJson("/api/v1/ads/{$this->ad->public_id}/similar")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    $this->getJson('/api/v1/ads/01ARZ3NDEKTSV4RRFFQ69G5FAV/similar')->assertNotFound();
});

it('compares by price alone where the category names no item', function (): void {
    $vans = [
        similarAd('Van at the price', [], 5_200_000, 'colombo', category: 'vans'),
        similarAd('Dear van', [], 20_000_000, 'colombo', category: 'vans'),
    ];
    $source = similarAd('My van', [], 5_000_000, 'kandy', category: 'vans');
    app(RebuildIndex::class)->run();

    // Both vans near its price first (the in-memory engine keeps them in the order made), then the dear one.
    expect(similarTo($source))->toBe([$this->hiace->public_id, $vans[0]->public_id, $vans[1]->public_id])
        ->and(similarTo($source))->not->toContain($source->public_id);
});
