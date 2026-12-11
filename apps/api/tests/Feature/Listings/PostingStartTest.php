<?php

declare(strict_types=1);

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Modules\Identity\Contracts\LegalDocuments;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Features\Features;
use Illuminate\Testing\TestResponse;

/**
 * Step 1 of the posting wizard (K-2-02, 09 §5.5, LST-04): where the ad goes, and before any field
 * is filled, that it is free, how long it runs and until when, and any free-ad limit. The same
 * checks guard the start of a draft.
 */
function quote(string $category, ?string $adType = null, string $locale = 'en'): TestResponse
{
    return test()->withHeaders(fromWebsite(['X-Locale' => $locale]))
        ->getJson('/api/v1/posting/quote?category='.$category.($adType ? "&ad_type={$adType}" : ''));
}

function startDraft(array $body): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', $body);
}

function changeCategory(string $slug, array $values): void
{
    Category::query()->where('slug', $slug)->update($values);
    CatalogueCache::bump();
}

beforeEach(function (): void {
    signInMemberByCode()->assertOk();
});

it('says a car ad is free and runs 60 days, until a date in Colombo time', function (): void {
    $this->travelTo('2026-11-27 20:00:00'); // 01:30 on 28 Nov in Colombo

    quote('cars')->assertOk()->assertJsonPath('data', [
        'category' => ['slug' => 'cars', 'path' => ['Vehicles', 'Cars']],
        'ad_type' => 'sell',
        'ad_types' => ['sell', 'wanted'],
        'free' => true,
        'lifetime_days' => 60,
        'expires_on' => '2027-01-27',
        'review' => 'risk_based',
        // The review_minutes setting, until a week of decisions gives a measured time.
        'review_minutes' => 30,
        'limit' => null,
    ]);
    quote('houses-rent', 'rent', 'si')->assertOk()
        ->assertJsonPath('data.lifetime_days', 30)
        ->assertJsonPath('data.category.path.0', 'දේපළ');
    quote('pets')->assertJsonPath('data.review', 'always_manual');
});

it('starts a draft with the brand and model a suggestion gave, and lists it to resume', function (): void {
    $draft = startDraft(['category' => 'cars', 'ad_type' => 'sell', 'presets' => [['key' => 'vehicle_brand', 'value' => 'toyota'], ['key' => 'vehicle_model', 'value' => 'toyota_axio']]])
        ->assertCreated()
        ->assertJsonPath('data.category.slug', 'cars')
        ->assertJsonPath('data.step', 2)
        ->assertJsonPath('data.values', [
            ['key' => 'vehicle_brand', 'field' => 'Brand', 'value' => 'toyota', 'label' => 'Toyota'],
            ['key' => 'vehicle_model', 'field' => 'Model', 'value' => 'toyota_axio', 'label' => 'Axio'],
        ])->json('data.id');

    $this->withHeaders(fromWebsite())->getJson('/api/v1/posting/drafts')->assertOk()->assertJsonPath('data.0.id', $draft);
    $this->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$draft}")->assertOk()->assertJsonPath('data.ad_type', 'sell');
    $this->withHeaders(fromWebsite())->deleteJson("/api/v1/posting/drafts/{$draft}")->assertNoContent();
    expect(ListingDraft::query()->count())->toBe(0);
});

it('refuses a model that is not of the brand, and values that are not choices', function (): void {
    startDraft(['category' => 'cars', 'ad_type' => 'sell', 'presets' => [['key' => 'vehicle_brand', 'value' => 'honda'], ['key' => 'vehicle_model', 'value' => 'toyota_axio']]])
        ->assertUnprocessable()->assertJsonPath('error.fields', ['presets.vehicle_model' => ['This value is not one of the choices.']]);
    startDraft(['category' => 'cars', 'ad_type' => 'sell', 'presets' => [['key' => 'colour_of_dreams', 'value' => 'blue']]])->assertUnprocessable();
    startDraft(['category' => 'cars', 'ad_type' => 'sell', 'presets' => [['value' => 'toyota']]])->assertUnprocessable();
    expect(ListingDraft::query()->count())->toBe(0);
});

it('refuses categories that take no ads, and ad types a category does not take', function (): void {
    quote('vehicles')->assertNotFound()->assertJsonPath('error.code', 'category_not_found'); // a group, not a leaf
    quote('atlantis')->assertNotFound();
    quote('cars', 'rent')->assertUnprocessable()->assertJsonPath('error.code', 'ad_type_not_allowed');

    changeCategory('pets', ['review_mode' => 'blocked']);
    quote('pets')->assertForbidden()->assertJsonPath('error.code', 'category_blocked');
});

it('asks for an identity check where the category needs one, which is not open yet', function (): void {
    changeCategory('farm', ['required_verification' => 'id']);

    quote('farm')->assertForbidden()->assertJsonPath('error.code', 'verification_unavailable');
    startDraft(['category' => 'farm', 'ad_type' => 'sell'])->assertForbidden();
});

it('asks for the terms in force first', function (): void {
    $documents = app(LegalDocuments::class);
    $documents->publish($documents->draft(LegalDocumentKind::Terms, [
        'title_en' => 'Terms', 'title_si' => 'නියම', 'title_ta' => 'விதிமுறைகள்', 'body_en' => 'Text', 'body_si' => 'පාඨය', 'body_ta' => 'உரை',
    ], 1), 1, 'Approved by the owner');

    quote('cars')->assertStatus(409)->assertJsonPath('error.code', 'documents_pending');
});

it('applies a free-ad limit for private sellers once one is set, counted across the top category', function (): void {
    $member = User::query()->sole();
    quote('cars')->assertJsonPath('data.limit', null); // at launch: no limit (BR2)

    changeCategory('cars', ['free_active_ads_private' => 2]);
    Listing::factory()->in('vans')->status(ListingStatus::Live)->state(['user_id' => $member->id])->create();
    Listing::factory()->status(ListingStatus::Sold)->state(['user_id' => $member->id])->create(); // sold ads do not count
    quote('cars')->assertOk()->assertJsonPath('data.limit', ['max' => 2, 'used' => 1]);

    Listing::factory()->status(ListingStatus::PendingReview)->state(['user_id' => $member->id])->create();
    quote('cars')->assertStatus(409)->assertJsonPath('error.code', 'free_limit_reached')
        ->assertJsonPath('error.message', 'Your free ads in Vehicles have reached the limit for a private seller (2). Mark one as sold, or become a business account (free now).');

    // Traders are not limited here.
    $member->forceFill(['kind' => 'trader'])->save();
    quote('cars')->assertOk()->assertJsonPath('data.limit', null);
});

it('keeps each member\'s drafts to themselves', function (): void {
    $draft = startDraft(['category' => 'cars', 'ad_type' => 'sell'])->assertCreated()->json('data.id');

    $this->travel(31)->seconds();
    signInMemberByCode('+94771111111')->assertOk();
    // A new request reads who is signed in again (the test keeps Sanctum's guard between requests).
    $this->app['auth']->forgetGuards();
    $this->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$draft}")->assertNotFound();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/posting/drafts')->assertOk()->assertJsonPath('data', []);
});

it('is closed while posting is switched off, and to guests', function (): void {
    app(Features::class)->set('posting', false, 1, 'A flood of scam ads');
    quote('cars')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');

    app(Features::class)->set('posting', true, 1, 'Back to normal');
    auth()->guard('web')->logout();
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/posting/quote?category=cars')->assertUnauthorized();
});

it('forgets drafts 30 days after their last change', function (): void {
    startDraft(['category' => 'cars', 'ad_type' => 'sell'])->assertCreated();

    $this->travel(31)->days();
    $this->artisan('retention:run')->assertSuccessful();
    expect(ListingDraft::query()->count())->toBe(0);
});
