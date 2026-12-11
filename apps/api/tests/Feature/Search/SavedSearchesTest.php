<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Models\MemberNotification;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Models\SavedSearch;
use App\Modules\Search\Models\SearchAlertDelivery;
use Illuminate\Testing\TestResponse;

/**
 * Saved searches and their daily digest (K-4-12, SRC-06, SRC-07): a member saves a results page,
 * and each morning hears once of the ads that came on the site since, found as the page would
 * find them; never one message per ad.
 */
function savedSearches(string $method, string $path = '', array $body = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->json($method, "/api/v1/me/searches{$path}", $body);
}

function newCarAd(string $title, array $values, array $state = []): Listing
{
    return Listing::factory()->in('cars')->create([
        'title' => $title, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60),
        'attribute_values' => $values, ...$state,
    ]);
}

const SAVED_TOYOTA_HYBRIDS = ['address' => ['category' => 'cars', 'q' => 'toyota', 'fuel' => 'hybrid', 'page' => '3', 'sort' => 'newest'], 'path' => '/ads/sri-lanka/cars?q=toyota&fuel=hybrid'];

beforeEach(function (): void {
    actAs('+94770000001');
    $this->me = User::query()->orderByDesc('id')->firstOrFail();
});

it('saves a results page once, with its alert on, and describes it in the reader\'s language', function (): void {
    $id = savedSearches('POST', '', SAVED_TOYOTA_HYBRIDS)->assertCreated()
        ->assertJsonPath('data.q', 'toyota')
        ->assertJsonPath('data.category', ['slug' => 'cars', 'name' => 'Cars'])
        ->assertJsonPath('data.place', null)
        ->assertJsonPath('data.filters', 1)
        ->assertJsonPath('data.alerts', 'daily')
        ->assertJsonPath('data.path', '/ads/sri-lanka/cars?q=toyota&fuel=hybrid')
        ->json('data.id');
    // The same page again, another page of it, another order: the search saved before.
    savedSearches('POST', '', ['address' => ['fuel' => 'hybrid', 'q' => 'toyota', 'category' => 'cars', 'page' => '1'], 'path' => '/ads/sri-lanka/cars?fuel=hybrid&q=toyota'])
        ->assertOk()->assertJsonPath('data.id', $id);

    savedSearches('POST', '', ['address' => ['category' => 'cars', 'item' => 'toyota,toyota_axio', 'place' => 'kandy'], 'path' => '/ads/kandy/cars/toyota/toyota_axio'])->assertCreated();
    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'si'])->getJson('/api/v1/me/searches')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.item', ['Toyota', 'Axio'])
        ->assertJsonPath('data.0.place.slug', 'kandy')
        ->assertJsonPath('data.0.category.name', fn (string $name): bool => preg_match('/\p{Sinhala}/u', $name) === 1)
        ->assertJsonPath('data.1.id', $id);
});

it('saves only a search that can run, with a page of the website, and only so many', function (): void {
    savedSearches('POST', '', ['address' => ['category' => 'spaceships'], 'path' => '/ads/sri-lanka/spaceships'])->assertNotFound();
    savedSearches('POST', '', ['address' => ['q' => 'axio'], 'path' => 'https://example.com/ads'])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['path']]]);

    config(['search.saved.max' => 1]);
    savedSearches('POST', '', ['address' => ['q' => 'axio'], 'path' => '/ads?q=axio'])->assertCreated();
    savedSearches('POST', '', ['address' => ['q' => 'aqua'], 'path' => '/ads?q=aqua'])->assertStatus(409)
        ->assertJsonPath('error.code', 'saved_searches_full')
        ->assertJsonPath('error.message', 'You can save at most 1 searches. Remove one to save this one.');
});

it('turns an alert off, removes a search, and keeps each member\'s searches their own', function (): void {
    $id = savedSearches('POST', '', SAVED_TOYOTA_HYBRIDS)->json('data.id');
    savedSearches('PATCH', "/{$id}", ['alerts' => 'off'])->assertOk()->assertJsonPath('data.alerts', 'off');
    savedSearches('PATCH', "/{$id}", ['alerts' => 'hourly'])->assertStatus(422);

    actAs('+94770000002');
    savedSearches('PATCH', "/{$id}", ['alerts' => 'daily'])->assertNotFound();
    savedSearches('DELETE', "/{$id}")->assertNoContent();
    expect(SavedSearch::query()->count())->toBe(1);

    actAs('+94770000001');
    savedSearches('DELETE', "/{$id}")->assertNoContent();
    expect(SavedSearch::query()->count())->toBe(0);
    savedSearches('GET')->assertOk()->assertJsonCount(0, 'data');
});

it('tells the member once a day of the new ads its page would find, and never of older ones', function (): void {
    newCarAd('Toyota Aqua 2015', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_aqua', 'fuel' => 'hybrid'], ['published_at' => now()->subHour()]);
    savedSearches('POST', '', SAVED_TOYOTA_HYBRIDS)->assertCreated();
    $this->travel(1)->hours();
    $new = newCarAd('Toyota Aqua 2017', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_aqua', 'fuel' => 'hybrid']);
    newCarAd('Toyota Axio 2014', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'fuel' => 'petrol']);
    newCarAd('Honda Vezel', ['vehicle_brand' => 'honda', 'vehicle_model' => 'honda_vezel', 'fuel' => 'hybrid']);
    app(RebuildIndex::class)->run();

    $this->artisan('search:alerts')->assertSuccessful();
    $notice = MemberNotification::query()->where('user_id', $this->me->id)->sole();
    expect($notice->type->value)->toBe('search_alert')
        ->and(SearchAlertDelivery::query()->sole()->only(['listing_ids', 'found', 'channel']))->toBe(['listing_ids' => [$new->public_id], 'found' => 1, 'channel' => 'notice']);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/notifications?group=alerts')->assertOk()
        ->assertJsonPath('data.0.group', 'alerts')
        ->assertJsonPath('data.0.title', 'New ads for your saved search')
        ->assertJsonPath('data.0.text', 'One new ad for “toyota” · Cars since your last alert.')
        ->assertJsonPath('data.0.path', '/ads/sri-lanka/cars?q=toyota&fuel=hybrid');

    // The same day: nothing more, whatever comes.
    $this->travel(2)->hours();
    newCarAd('Toyota Prius 2016', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_prius', 'fuel' => 'hybrid']);
    newCarAd('Toyota Aqua 2018', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_aqua', 'fuel' => 'hybrid']);
    app(RebuildIndex::class)->run();
    $this->artisan('search:alerts')->assertSuccessful();
    expect(MemberNotification::query()->where('user_id', $this->me->id)->count())->toBe(1);

    // The next morning: one digest of the two.
    $this->travel(20)->hours();
    $this->artisan('search:alerts')->assertSuccessful();
    expect(MemberNotification::query()->where('user_id', $this->me->id)->count())->toBe(2);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/notifications?group=alerts')
        ->assertJsonPath('data.0.text', '2 new ads for “toyota” · Cars since your last alert.');

    // Nothing new, or the alert off: no digest.
    $this->travel(1)->days();
    $this->artisan('search:alerts')->assertSuccessful();
    SavedSearch::query()->update(['alerts' => 'off']);
    $this->travel(1)->days();
    newCarAd('Toyota Aqua 2019', ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_aqua', 'fuel' => 'hybrid']);
    app(RebuildIndex::class)->run();
    $this->artisan('search:alerts')->assertSuccessful();
    expect(MemberNotification::query()->where('user_id', $this->me->id)->count())->toBe(2);
});

it('is for signed-in members only', function (): void {
    app('auth')->forgetGuards();
    $this->flushSession();
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/searches')->assertUnauthorized();
});

it('notes when the member opens a saved search, and removes one unused for 12 months (K-4-19)', function (): void {
    $kept = (string) savedSearches('POST', '', ['address' => ['q' => 'axio'], 'path' => '/ads?q=axio'])->assertCreated()->json('data.id');
    $opened = (string) savedSearches('POST', '', ['address' => ['q' => 'aqua'], 'path' => '/ads?q=aqua'])->assertCreated()->json('data.id');
    $alerted = (string) savedSearches('POST', '', ['address' => ['q' => 'vitz'], 'path' => '/ads?q=vitz'])->assertCreated()->json('data.id');

    $this->travel(11)->months();
    savedSearches('POST', "/{$opened}/opened")->assertNoContent();
    SavedSearch::query()->where('public_id', $alerted)->sole()->forceFill(['last_notified_at' => now()])->save();
    expect(SavedSearch::query()->where('public_id', $opened)->sole()->last_opened_at)->not->toBeNull();

    // Another member's search is not theirs to mark.
    actAs('+94770000002');
    savedSearches('POST', "/{$kept}/opened")->assertNoContent();
    expect(SavedSearch::query()->where('public_id', $kept)->sole()->last_opened_at)->toBeNull();

    $this->travel(2)->months();
    $this->artisan('retention:run')->assertSuccessful();

    expect(SavedSearch::query()->pluck('public_id')->sort()->values()->all())->toBe(collect([$opened, $alerted])->sort()->values()->all());
});
