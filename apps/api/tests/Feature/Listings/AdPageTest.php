<?php

declare(strict_types=1);

use App\Modules\Catalogue\Models\Category;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Models\Listing;
use App\Shared\I18n\Locale;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * The ad page's data (K-2-12, 09 §5.4) and what the public may see of an ad (12 §3.6): live ads
 * in full; sold or ended ones for 30 days, not available; removed or older ones gone (410); ads
 * in review, returned or paused not at all (404).
 */
function publicAd(string $id, string $locale = 'en'): TestResponse
{
    // As a visitor: no session, no member.
    app('auth')->forgetGuards();

    return test()->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => $locale])->getJson("/api/v1/ads/{$id}");
}

beforeEach(function (): void {
    Storage::fake('media');
    signInMemberByCode()->assertOk();
    $draft = finishedCar(['values' => [...CAR_VALUES, 'chassis_no' => 'NZE161-1234567']]);
    $this->id = (string) submitDraft($draft)->assertCreated()->json('data.id');
    $this->listing = Listing::query()->where('public_id', $this->id)->firstOrFail();
});

it('shows the area of a pin the seller put on the map, never the exact place (D28)', function (): void {
    app(ListingLifecycle::class)->approve($this->id, 1);
    // A car's form has no map field.
    publicAd($this->id)->assertOk()->assertJsonPath('data.map', null);

    // As a land sale with a pin at Colombo Fort (6.934521, 79.842913).
    $this->listing->forceFill([
        'category_id' => Category::query()->where('key', 'property.land_sale')->value('id'),
        'attribute_values' => ['map_pin' => ['lat' => 6.934521, 'lng' => 79.842913]],
    ])->save();

    $ad = publicAd($this->id)->assertOk()
        // The nearest point of the 0.005° grid, and the circle that covers the place.
        ->assertJsonPath('data.map', ['lat' => 6.935, 'lng' => 79.845, 'radius_m' => 500])
        ->json('data');
    expect(json_encode($ad))->not->toContain('6.934521')
        ->and(json_encode($ad))->not->toContain('79.842913')
        // Never among the facts either.
        ->and(collect($ad['facts'])->pluck('field'))->not->toContain('Approximate location on map');

    // No pin: no map.
    $this->listing->forceFill(['attribute_values' => []])->save();
    publicAd($this->id)->assertOk()->assertJsonPath('data.map', null);
});

it('shows a live ad as buyers see it, without its private fields or phone numbers', function (): void {
    app(ListingLifecycle::class)->approve($this->id, 1);

    $ad = publicAd($this->id)->assertOk()
        ->assertJsonPath('data.status', 'live')
        ->assertJsonPath('data.available', true)
        ->assertJsonPath('data.slug', 'toyota-axio-2017-one-owner')
        ->assertJsonPath('data.title', 'Toyota Axio 2017, one owner')
        ->assertJsonPath('data.text_lang', 'en')
        ->assertJsonPath('data.category.path', ['Vehicles', 'Cars'])
        // The breadcrumb's trail, with slugs, and the condition for structured data (K-3-15).
        ->assertJsonPath('data.category.trail', [['slug' => 'vehicles', 'name' => 'Vehicles'], ['slug' => 'cars', 'name' => 'Cars']])
        ->assertJsonPath('data.condition', 'used')
        ->assertJsonPath('data.price', ['amount_minor' => 485_000_000, 'currency' => 'LKR', 'period' => null])
        ->assertJsonPath('data.place', ['city' => 'Angulana', 'district' => 'Colombo'])
        ->assertJsonPath('data.seller.kind', 'private')
        ->assertJsonPath('data.seller.phone_verified', true)
        ->assertJsonPath('data.seller.live_ads', 1)
        ->assertJsonPath('data.contact', ['chat' => true, 'phone' => true, 'whatsapp' => true])
        ->json('data');

    $facts = collect($ad['facts']);
    expect($facts->firstWhere('field', 'Brand'))->toBe(['field' => 'Brand', 'label' => 'Toyota', 'key' => false])
        ->and($facts->firstWhere('field', 'Year of manufacture')['key'])->toBeTrue()
        ->and(json_encode($ad))->not->toContain('NZE161')
        ->and(json_encode($ad))->not->toContain('077 123 4567')
        ->and($ad['photos'][0]['full'])->toContain('/api/v1/media/ads/')
        // Four sizes, each with its width, for the page's srcset (K-3-19; medium since 10 Dec 2026).
        ->and($ad['photos'][0]['screen'])->toEndWith('/screen')
        ->and($ad['photos'][0]['medium'])->toEndWith('/medium')
        ->and([$ad['photos'][0]['screen_width'], $ad['photos'][0]['medium_width'], $ad['photos'][0]['thumb_width']])
        ->toBe([min(1280, (int) $ad['photos'][0]['width']), min(800, (int) $ad['photos'][0]['width']), min(480, (int) $ad['photos'][0]['width'])])
        ->and($ad['safety']['short'])->toBeString()->not->toBe('')
        ->and($ad['safety']['checklist'])->not->toBe([]);

    $sinhala = publicAd($this->id, 'si')->json('data');
    expect($sinhala['category']['path'])->toBe(['වාහන', 'කාර්'])
        ->and($sinhala['safety']['short'])->toMatch('/\p{Sinhala}/u');
});

it('serves the photos of a shown ad for caches, and stops at once when the ad is removed', function (): void {
    app(ListingLifecycle::class)->approve($this->id, 1);
    $photo = (string) publicAd($this->id)->json('data.photos.0.full');

    $response = test()->get($photo)->assertOk()->assertHeader('Content-Type', 'image/webp');
    test()->get((string) publicAd($this->id)->json('data.photos.0.screen'))->assertOk()->assertHeader('Content-Type', 'image/webp');
    expect((string) $response->headers->get('Cache-Control'))->toContain('public')
        ->and($response->headers->getCookies())->toBe([]);

    app(ListingLifecycle::class)->remove($this->id, 1, 'P01', 'An imitation firearm, which the rules do not allow.');
    test()->get($photo)->assertNotFound();
    publicAd($this->id)->assertStatus(410)->assertJsonPath('error.code', 'ad_gone')->assertJsonPath('error.message', 'This ad is no longer on Marketeka.');
});

it('keeps a sold ad for 30 days, not available, then it is gone', function (): void {
    app(ListingLifecycle::class)->approve($this->id, 1);
    app(ListingStateMachine::class)->markSold($this->listing->refresh(), $this->listing->user_id);

    publicAd($this->id)->assertOk()->assertJsonPath('data.status', 'sold')->assertJsonPath('data.available', false);

    $this->travel(31)->days();
    publicAd($this->id)->assertStatus(410);
});

it('says how an ad\'s page is shown, for the website\'s status code (K-3-17)', function (): void {
    $state = fn (): TestResponse => test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/ads/{$this->id}/state");

    // Not on the site yet: as if it did not exist.
    $state()->assertNotFound()->assertJsonPath('error.code', 'not_found');

    app(ListingLifecycle::class)->approve($this->id, 1);
    $state()->assertOk()->assertExactJson(['data' => ['state' => 'public']]);

    app(ListingStateMachine::class)->markSold($this->listing->refresh(), $this->listing->user_id);
    $state()->assertOk()->assertExactJson(['data' => ['state' => 'ended']]);

    $this->travel(31)->days();
    $state()->assertStatus(410)->assertJsonPath('error.code', 'ad_gone');
});

it('does not show an ad that is not on the site', function (): void {
    publicAd($this->id)->assertNotFound();
    test()->get(str_replace('/full', '/thumb', '/api/v1/media/ads/'.$this->listing->media()->value('public_id').'/full'))->assertNotFound();

    app(ListingLifecycle::class)->returnToSeller($this->id, 1, 'C05', 'Photo 1 shows a phone number; take it out.');
    publicAd($this->id)->assertNotFound();
    publicAd('01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertNotFound();
});

it('says what a rent\'s price is for, on its page and on its card (K-2-10)', function (): void {
    $rent = chatAd(User::factory()->create(), ['ad_type' => 'rent', 'price_minor' => 5_000_000, 'price_period' => 'month']);

    publicAd($rent->public_id)->assertOk()
        ->assertJsonPath('data.price', ['amount_minor' => 5_000_000, 'currency' => 'LKR', 'period' => 'month']);

    $card = app(AdCards::class)->of([$rent->public_id], Locale::English)[$rent->public_id] ?? null;
    expect($card?->pricePeriod)->toBe('month');
});
