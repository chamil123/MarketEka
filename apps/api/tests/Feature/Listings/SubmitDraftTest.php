<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Models\Location;
use App\Modules\Listings\Actions\QualityScore;
use App\Modules\Listings\Actions\ReviewTimes;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Listings\Models\ListingStatusChange;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TestPhotos;

/**
 * Step 5 of posting (K-2-08; 09 §5.5): a finished draft becomes an ad sent for review, checked
 * again first, and refused when it repeats another of the member's ads (K-2-16, FR-L7).
 */
beforeEach(function (): void {
    Storage::fake('media');
    signInMemberByCode()->assertOk();
});

it('posts a finished draft: an ad waiting for review, with its photos, and the draft is gone', function (): void {
    $draft = newDraft();
    $cover = uploadPhoto($draft)['id'];
    $second = uploadPhoto($draft, TestPhotos::jpeg(TestPhotos::noise(1200, 900, 41)))['id'];
    saveDraft($draft, ['details' => carDetails(['values' => [...CAR_VALUES, 'chassis_no' => 'NZE161-1234567']])])->assertOk();
    saveDraft($draft, ['place' => ['district' => 'colombo', 'city' => 'angulana'], 'contact' => ['phones' => ['077 123 4567'], 'whatsapp' => true]])->assertOk();
    test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$draft}")->assertJsonPath('data.missing', []);

    $response = submitDraft($draft)->assertCreated()
        ->assertJsonPath('data.status', 'pending_review')
        ->assertJsonPath('data.title', 'Toyota Axio 2017, one owner')
        ->assertJsonPath('data.price', ['amount_minor' => 485_000_000, 'currency' => 'LKR'])
        ->assertJsonPath('data.place', ['district' => 'Colombo', 'city' => 'Angulana'])
        ->assertJsonPath('data.photo_count', 2)
        ->assertJsonPath('data.review', ['mode' => 'risk_based', 'usual_minutes' => 30])
        ->assertJsonPath('data.history.0.status', 'pending_review')
        ->assertJsonPath('data.history.0.reason', null)
        ->assertJsonPath('data.published_at', null);
    expect($response->json('data.cover_url'))->toContain("/media/photos/{$cover}/thumb")
        ->and($response->json('data.submitted_at'))->toBeString();

    $listing = Listing::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    $colombo = Location::query()->where('slug', 'colombo')->firstOrFail();
    expect($listing->status)->toBe(ListingStatus::PendingReview)
        ->and($listing->slug)->toBe('toyota-axio-2017-one-owner')
        ->and($listing->condition)->toBe('used')
        ->and($listing->price_period)->toBeNull()
        ->and($listing->seller_kind)->toBe('private')
        ->and($listing->district_id)->toBe($colombo->id)
        ->and($listing->province_id)->toBe($colombo->parent_id)
        ->and($listing->attribute_values)->toHaveKey('vehicle_brand', 'toyota')
        // A private field (07: chassis number) is kept encrypted, apart from what buyers see.
        ->and($listing->attribute_values)->not->toHaveKey('chassis_no')
        ->and($listing->private_values)->toBe(['chassis_no' => 'NZE161-1234567'])
        ->and($listing->allow_whatsapp)->toBeTrue()
        ->and($listing->contact_phone_ids)->toHaveCount(1)
        ->and($listing->media_count)->toBe(2)
        ->and($listing->cover_media_id)->toBe(photoRow($cover)->id)
        ->and($listing->content_hash)->toMatch('/^[0-9a-f]{64}$/')
        // Worked out from what the seller gave (K-3-08): 2 photos, 10 of 18 fields, the text, a price.
        ->and($listing->quality_score)->toBe(QualityScore::of(app(AttributeRules::class)->formOf($listing->category_id), $listing->attribute_values, 2, $listing->description, 485_000_000))
        ->and($listing->quality_score)->toBeGreaterThan(40)
        ->and(photoRow($second)->listing_id)->toBe($listing->id)
        ->and(photoRow($second)->draft_id)->toBeNull()
        ->and(photoRow($second)->position)->toBe(1)
        ->and(ListingDraft::query()->where('public_id', $draft)->exists())->toBeFalse();

    $change = ListingStatusChange::query()->where('listing_id', $listing->id)->sole();
    expect($change->from_status)->toBe(ListingStatus::Draft)
        ->and($change->actor_id)->toBe($listing->user_id);

    test()->withHeaders(fromWebsite())->getJson("/api/v1/me/listings/{$listing->public_id}")->assertOk()
        ->assertJsonPath('data.status', 'pending_review')
        ->assertJsonPath('data.category.path', ['Vehicles', 'Cars']);
});

it('says which steps are missing, and refuses to post until they are done', function (): void {
    $draft = newDraft();
    test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$draft}")->assertJsonPath('data.missing', ['photos', 'details', 'place']);

    submitDraft($draft)->assertUnprocessable()
        ->assertJsonPath('error.code', 'draft_incomplete')
        ->assertJsonPath('error.fields.photos.0', 'Add the photos this ad needs.')
        ->assertJsonPath('error.fields.details.0', 'Fill in the details.')
        ->assertJsonPath('error.fields.place.0', 'Add the place and how buyers reach you.');
    expect(Listing::query()->count())->toBe(0);
});

it('posts a wanted ad without photos', function (): void {
    $draft = newDraft('cars', 'wanted');
    saveDraft($draft, ['details' => carDetails(['price' => null, 'values' => ['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio']])])->assertOk();
    saveDraft($draft, ['place' => ['district' => 'colombo', 'city' => 'angulana'], 'contact' => ['phones' => [], 'whatsapp' => false]])->assertOk();

    submitDraft($draft)->assertCreated()
        ->assertJsonPath('data.photo_count', 0)
        ->assertJsonPath('data.cover_url', null)
        ->assertJsonPath('data.price', null);
});

it('keeps what a rent is for in the ad', function (): void {
    $draft = newDraft('rentals', 'rent');
    uploadPhoto($draft);
    saveDraft($draft, ['details' => [
        'values' => ['rental_vehicle_type' => 'van', 'driver_option' => 'with_driver', 'rate_period' => 'day'],
        'title' => 'KDH van with driver for tours',
        'description' => 'Air conditioned, 14 seats, experienced driver for island tours.',
        'price' => '12000',
        'price_confirmed' => true,
    ]])->assertOk()
        // The preview says what the price is for before the ad is posted (K-2-10).
        ->assertJsonPath('data.details.price.period', 'day');
    saveDraft($draft, ['place' => ['district' => 'colombo', 'city' => 'angulana'], 'contact' => ['phones' => ['077 123 4567']]])->assertOk();

    $id = submitDraft($draft)->assertCreated()->assertJsonPath('data.price_period', 'day')->json('data.id');
    expect(Listing::query()->where('public_id', $id)->value('price_period'))->toBe('day');
});

it('waits while a photo is still being checked', function (): void {
    $draft = finishedCar();
    ListingMedia::query()->update(['status' => PhotoStatus::Uploaded->value]);

    submitDraft($draft)->assertStatus(409)->assertJsonPath('error.code', 'photos_processing');
});

it('checks the values again against the category form', function (): void {
    $draft = finishedCar();
    $row = ListingDraft::query()->where('public_id', $draft)->firstOrFail();
    $row->payload = [...$row->payload, 'attributes' => [...CAR_VALUES, 'year_made' => 1800]];
    $row->save();

    submitDraft($draft)->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJson(['error' => ['fields' => []]]);
    expect(array_keys((array) submitDraft($draft)->json('error.fields')))->toBe(['details.values.year_made']);
});

it('refuses an ad that repeats one of the member ads on the site (K-2-16)', function (): void {
    $photo = TestPhotos::jpeg(TestPhotos::noise(1200, 900, 77));
    submitDraft(finishedCar(photo: $photo))->assertCreated();

    // The same photo, even reduced and with another title.
    $again = finishedCar(['title' => 'Axio for sale, excellent condition'], TestPhotos::jpeg(imagescale(TestPhotos::noise(1200, 900, 77), 800, 600), 70));
    submitDraft($again)->assertStatus(409)
        ->assertJsonPath('error.code', 'duplicate_ad')
        ->assertJsonPath('error.message', 'This repeats your ad “Toyota Axio 2017, one owner”, which is still on Marketeka. Post each item once.');

    // The same title, written differently, at the same price, with other photos.
    submitDraft(finishedCar(['title' => 'TOYOTA axio 2017 - one owner!']))->assertStatus(409)->assertJsonPath('error.code', 'duplicate_ad');

    // A dealer's second Axio: same title, its own photos and price.
    submitDraft(finishedCar(['price' => '47 lakhs']))->assertCreated();
    expect(Listing::query()->count())->toBe(2);
});

it('lets an item be posted again once its ad has left the site', function (): void {
    $photo = TestPhotos::jpeg(TestPhotos::noise(1200, 900, 78));
    submitDraft(finishedCar(photo: $photo))->assertCreated();
    Listing::query()->update(['status' => ListingStatus::Sold->value]);

    submitDraft(finishedCar(photo: $photo))->assertCreated();
});

it('does not compare plain photos, which all look alike', function (): void {
    $white = imagecreatetruecolor(1000, 750);
    imagefill($white, 0, 0, (int) imagecolorallocate($white, 245, 245, 245));
    submitDraft(finishedCar(['price' => '40 lakhs'], TestPhotos::jpeg($white)))->assertCreated();

    submitDraft(finishedCar(['price' => '41 lakhs'], TestPhotos::jpeg($white)))->assertCreated();
});

it('counts only posted ads towards the daily limit', function (): void {
    $empty = newDraft();
    foreach (range(1, 6) as $ignored) {
        submitDraft($empty)->assertUnprocessable();
    }
    submitDraft(finishedCar())->assertCreated();

    config(['limits.limits.ad_posting' => [['max' => 2, 'per' => 86_400, 'by' => 'user']]]);
    submitDraft(finishedCar(['price' => '47 lakhs']))->assertCreated();
    submitDraft(finishedCar(['price' => '46 lakhs']))->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
});

it('shows a member only their own ads', function (): void {
    $id = submitDraft(finishedCar())->assertCreated()->json('data.id');
    $draft = newDraft();

    $this->travel(31)->seconds();
    signInMemberByCode('+94770000001')->assertOk();
    $this->app['auth']->forgetGuards();

    test()->withHeaders(fromWebsite())->getJson("/api/v1/me/listings/{$id}")->assertNotFound();
    submitDraft($draft)->assertNotFound();
});

it('tells sellers the measured review time once a week has enough decisions', function (): void {
    expect(app(ReviewTimes::class)->usualMinutes())->toBe(30);

    $user = (int) Listing::query()->max('user_id');
    foreach (range(1, 11) as $i) {
        $listing = Listing::factory()->create(['status' => ListingStatus::Live]);
        $sent = now()->subHours(3);
        ListingStatusChange::query()->insert([
            ['listing_id' => $listing->id, 'from_status' => 'draft', 'to_status' => 'pending_review', 'actor_type' => 'user', 'actor_id' => $user, 'rule_code' => null, 'note' => null, 'created_at' => $sent],
            ['listing_id' => $listing->id, 'from_status' => 'pending_review', 'to_status' => 'live', 'actor_type' => 'staff', 'actor_id' => 1, 'rule_code' => null, 'note' => null, 'created_at' => $sent->copy()->addMinutes($i * 4)],
        ]);
    }
    cache()->forget('listings.review_minutes');

    // Decisions after 4, 8 … 44 minutes: the median is 24, shown as about 25.
    expect(app(ReviewTimes::class)->usualMinutes())->toBe(25);
});
