<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Contracts\SynonymEditor;
use App\Modules\Catalogue\Models\SearchSynonym;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Actions\Spelling;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;

/**
 * The results page's data (K-3-10): the ads' cards, the spelling correction when the words find
 * nothing, and what to leave out when nothing is found.
 */
function resultAd(string $category, string $title, array $values = [], array $state = []): Listing
{
    return Listing::factory()->in($category)->create([
        'title' => $title, 'attribute_values' => $values, 'status' => ListingStatus::Live,
        'published_at' => now(), 'expires_at' => now()->addDays(60), ...$state,
    ]);
}

function readyPhoto(Listing $ad, int $position): ListingMedia
{
    return ListingMedia::query()->create([
        'user_id' => $ad->user_id, 'listing_id' => $ad->id, 'status' => PhotoStatus::Ready, 'upload_type' => 'image/jpeg', 'upload_bytes' => 1000,
        'storage_key' => "photos/{$ad->id}-{$position}.webp", 'thumb_key' => "photos/{$ad->id}-{$position}-thumb.webp", 'width' => 1200, 'height' => 900, 'position' => $position,
    ]);
}

it('gives each ad found as a card: photo, title, price, key facts, place, time, seller kind', function (): void {
    $places = app(Places::class);
    $nugegoda = $places->bySlug('nugegoda');
    $car = resultAd('cars', 'Toyota Axio 2017', ['vehicle_brand' => 'toyota', 'year_made' => 2017, 'mileage_km' => 85000, 'fuel' => 'hybrid', 'transmission' => 'automatic'], [
        'price_minor' => 485_000_000, 'text_script' => 'latn', 'seller_kind' => 'trader', 'slug' => 'toyota-axio-2017',
        'province_id' => $places->find($nugegoda->parentId ?? 0)?->parentId, 'district_id' => $nugegoda?->parentId, 'city_id' => $nugegoda?->id,
        'published_at' => CarbonImmutable::parse('2026-11-30 04:00:00'), 'media_count' => 2,
    ]);
    $cover = readyPhoto($car, 0);
    readyPhoto($car, 1);
    $car->update(['cover_media_id' => $cover->id]);
    app(RebuildIndex::class)->run();

    $card = $this->getJson('/api/v1/search?q=axio', ['X-Locale' => 'si'])->assertOk()->json('data.ads.0');

    expect($card)->toMatchArray([
        'id' => $car->public_id, 'slug' => 'toyota-axio-2017', 'title' => 'Toyota Axio 2017', 'text_lang' => 'en', 'ad_type' => 'sell',
        'price' => ['amount_minor' => 485_000_000, 'currency' => 'LKR', 'period' => null],
        'place' => ['city' => 'නුගේගොඩ', 'district' => 'කොළඹ'],
        'photo_count' => 2, 'seller_kind' => 'trader', 'published_at' => '2026-11-30T04:00:00Z',
    ])
        // The category's card fields, in its form's order, worded in the page's language;
        // numbers grouped, years not. Transmission is not a card field.
        ->and($card['facts'][0])->toBe('2017')
        ->and($card['facts'][1])->toStartWith('85,000 ')
        ->and($card['facts'])->toHaveCount(3)
        ->and($card['photo'])->toContain("/media/ads/{$cover->public_id}/thumb");
});

it('words a yes as its field\'s name, leaves out a no, and shows an ad without photos with none', function (): void {
    $tv = resultAd('tvs', 'Samsung smart TV', ['condition' => 'used', 'screen_size_in' => 55, 'smart_tv' => true]);
    $plain = resultAd('tvs', 'Old TV', ['condition' => 'used', 'screen_size_in' => 21, 'smart_tv' => false]);
    app(RebuildIndex::class)->run();

    $cards = collect($this->getJson('/api/v1/search?category=tvs')->assertOk()->json('data.ads'))->keyBy('id')->all();

    $smart = app(AttributeRules::class)->form('tvs')?->field('smart_tv')?->label(Locale::English);
    expect($cards[$tv->public_id]['facts'])->toHaveCount(3)
        ->and(end($cards[$tv->public_id]['facts']))->toBe($smart)
        ->and($cards[$plain->public_id]['facts'])->toHaveCount(2)
        ->and($cards[$plain->public_id]['photo'])->toBeNull()
        ->and($cards[$plain->public_id]['photo_count'])->toBe(0);
});

it('never shows an ad that left the site while the index catches up', function (): void {
    $shown = resultAd('cars', 'Honda Fit one');
    $gone = resultAd('cars', 'Honda Fit two');
    app(RebuildIndex::class)->run();
    // Paused without the index hearing of it yet.
    Listing::query()->whereKey($gone->id)->update(['status' => ListingStatus::Paused]);

    expect($this->getJson('/api/v1/search?q=honda')->assertOk()->json('data.ads.*.id'))->toBe([$shown->public_id]);
});

it('corrects a word the search could not place, and says so', function (): void {
    $aqua = resultAd('cars', 'Toyota Aqua');
    app(RebuildIndex::class)->run();

    $data = $this->getJson('/api/v1/search?q=toyotya')->assertOk()->json('data');
    expect($data['corrected'])->toBe(['from' => 'toyotya', 'to' => 'toyota'])
        ->and(array_column($data['ads'], 'id'))->toBe([$aqua->public_id])
        ->and($data['relax'])->toBe([]);

    // In the script the buyer typed: වාහනන is one letter from the dictionary's වාහනය ("vehicle"),
    // ahead of the Tamil romanisation "vahanam" at two.
    expect($this->getJson('/api/v1/search?q='.urlencode('වාහනන'))->json('data.corrected'))->toBe(['from' => 'වාහනන', 'to' => 'වාහනය'])
        // A spelling the synonym dictionary already joins is found as it is, not corrected.
        ->and($this->getJson('/api/v1/search?q='.urlencode('වාහනය'))->json('data.corrected'))->toBeNull()
        // Words the search finds are left alone, and so is a query that finds ads.
        ->and($this->getJson('/api/v1/search?q=toyota')->json('data.corrected'))->toBeNull();
});

it('keeps the known words between searches, and uses a changed dictionary at once', function (): void {
    $spelling = app(Spelling::class);
    expect($spelling->suggest('velocipide'))->toBeNull();

    $group = SearchSynonym::query()->where('term', 'bicycle')->firstOrFail();
    app(SynonymEditor::class)->update($group->id, ['term' => 'bicycle', 'equivalents' => [...$group->equivalents, 'velocipede'], 'scope' => 'category', 'status' => 'active'], staffMember(StaffRole::ContentManager)->id);

    expect(app(Spelling::class)->suggest('velocipide'))->toBe('velocipede');
});

it('never changes a real word into another, and offers nothing it cannot find', function (): void {
    resultAd('cars', 'Toyota Aqua mint condition');
    app(RebuildIndex::class)->run();
    $spelling = app(Spelling::class);

    // "mint" is in an ad: houses have none, but the word is not misspelt.
    expect($spelling->suggest('mint'))->toBeNull()
        ->and($this->getJson('/api/v1/search?q=mint&category=houses-rent')->json('data.corrected'))->toBeNull()
        // Nothing near enough: no suggestion.
        ->and($spelling->suggest('qqqqzzzz'))->toBeNull()
        // Too short to judge.
        ->and($spelling->suggest('xq'))->toBeNull();
});

it('says what to leave out when nothing is found, with how many ads each finds', function (): void {
    $kandy = app(Places::class)->bySlug('kandy');
    resultAd('cars', 'Toyota Aqua', ['fuel' => 'hybrid'], ['district_id' => $kandy?->id, 'province_id' => $kandy?->parentId]);
    resultAd('cars', 'Honda Fit', ['fuel' => 'petrol'], ['district_id' => $kandy?->id, 'province_id' => $kandy?->parentId]);
    resultAd('houses-rent', 'Toyota garage house', [], ['ad_type' => AdType::Rent]);
    app(RebuildIndex::class)->run();

    // Hybrid Toyotas in Colombo: none. Without the filters: none in Colombo either. In all of Sri Lanka: one.
    $data = $this->getJson('/api/v1/search?q=toyota&category=cars&place=colombo&fuel=hybrid')->assertOk()->json('data');
    expect($data['total'])->toBe(0)
        ->and($data['ads'])->toBe([])
        ->and($data['relax'])->toBe([['kind' => 'place', 'count' => 1]]);

    // Diesel Toyotas in Kandy: none. Without the words: none either (no diesel car). Without the
    // filters: one. In all categories (and so without the filters): one car.
    $data = $this->getJson('/api/v1/search?q=toyota&category=cars&place=kandy&fuel=diesel')->assertOk()->json('data');
    expect($data['relax'])->toBe([['kind' => 'filters', 'count' => 1], ['kind' => 'category', 'count' => 1]]);

    // Cars in Kandy with words no ad has: everything in Kandy's cars without them.
    $data = $this->getJson('/api/v1/search?q=lamborghini&category=cars&place=kandy')->assertOk()->json('data');
    expect($data['corrected'])->toBeNull()
        ->and($data['relax'])->toBe([['kind' => 'words', 'count' => 2]]);
});
