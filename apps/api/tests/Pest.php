<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\Totp;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Database\Factories\StaffUserFactory;
use App\Modules\Identity\Models\StaffUser;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Notifications\Channels\ArrayDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\TestPhotos;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

// Feature tests run against a freshly migrated database: reference rows such as the
// Sri Lanka market are inserted by migrations, and most endpoints need them.
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // Messages "sent" in tests stay in memory (phpunit.xml: the array driver), one test at a time.
    ->beforeEach(fn () => ArrayDriver::reset())
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Architecture');

/*
|--------------------------------------------------------------------------
| Back-office helpers
|--------------------------------------------------------------------------
*/

/**
 * A staff account with TOTP set up (StaffUserFactory::PASSWORD, ::TOTP_SECRET) and these roles.
 */
function staffMember(StaffRole ...$roles): StaffUser
{
    return StaffUser::factory()->withTotp()->role(...$roles)->create();
}

/**
 * Signs the staff member in on the staff session, as a finished sign-in would.
 */
function signInAsStaff(StaffUser $staff): StaffUser
{
    Auth::guard('staff')->login($staff);

    return $staff;
}

/**
 * The validation errors the back office shows after a refused POST: they are flashed to the staff
 * session and shared with the next page.
 *
 * @return array<string, string>
 */
function staffErrorsOn(string $url): array
{
    $errors = [];
    test()->get($url)->assertInertia(function (Page $page) use (&$errors): void {
        $errors = (array) ($page->toArray()['props']['errors'] ?? []);
    });

    return $errors;
}

/** The message the back office flashed after a POST, as the next page shows it. */
function flashedOn(string $url): ?array
{
    $flash = null;
    test()->get($url)->assertInertia(function (Page $page) use (&$flash): void {
        $flash = $page->toArray()['props']['flash']['status'] ?? null;
    });

    return $flash;
}

/**
 * The code an authenticator app shows now for this secret.
 */
function totpNow(string $secret = StaffUserFactory::TOTP_SECRET): string
{
    return app(Totp::class)->codeAt($secret, now()->getTimestamp());
}

/**
 * The one-time code in the last message sent to this number (the array driver keeps messages).
 */
function lastCodeSentTo(string $e164): ?string
{
    foreach (array_reverse(ArrayDriver::$sent) as $message) {
        if ($message['destination'] === $e164 && preg_match('/\b(\d{6})\b/', $message['text'], $m) === 1) {
            return $m[1];
        }
    }

    return null;
}

/*
|--------------------------------------------------------------------------
| Member helpers
|--------------------------------------------------------------------------
*/

/** Headers of a request from the website, which Sanctum serves with a cookie session. */
function fromWebsite(array $extra = []): array
{
    return ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/', ...$extra];
}

/**
 * Signs a member in through the real code flow, from the website (or from an app, with
 * `$headers = []`). Later requests in the test act as that member.
 */
function signInMemberByCode(string $e164 = '+94771234567', array $headers = [], array $extra = [], bool $website = true): TestResponse
{
    // Headers set with withHeaders() stay for the rest of the test: an app sends no Origin or Referer.
    $headers = $website ? fromWebsite($headers) : ['Origin' => '', 'Referer' => '', ...$headers];
    test()->withHeaders($headers)->postJson('/api/v1/auth/otp', ['phone' => $e164])->assertOk();

    return test()->withHeaders($headers)->postJson('/api/v1/auth/otp/verify', ['phone' => $e164, 'code' => lastCodeSentTo($e164), ...$extra]);
}

/**
 * The fresh code a sensitive change needs (12 §1.3): to the member's phone, or their email when they
 * have none. Waits out the gap between codes first. Changes then work for ten minutes.
 */
function confirmItIsMe(string $sentTo = '+94771234567'): void
{
    test()->travel(31)->seconds();
    test()->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again')->assertOk();
    test()->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again/confirm', ['code' => lastCodeSentTo($sentTo)])->assertOk();
}

/*
|--------------------------------------------------------------------------
| Posting helpers (K-2-03 to K-2-08)
|--------------------------------------------------------------------------
*/

const CAR_VALUES = [
    'condition' => 'used', 'vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'body_type' => 'saloon',
    'year_made' => 2017, 'mileage_km' => 85000, 'fuel' => 'petrol', 'transmission' => 'automatic', 'engine_cc' => 1500,
    'registered_owner' => true,
];

function carDetails(array $changes = []): array
{
    return [
        'values' => CAR_VALUES,
        'title' => 'Toyota Axio 2017, one owner',
        'description' => 'Well kept, full service record at the agent. Leasing cleared.',
        'price' => '48.5 lakhs',
        'negotiable' => true,
        ...$changes,
    ];
}

function fieldError(string $key, string|Closure $expected): Closure
{
    // An ApiError's `fields` keys contain dots (details.title), which JSON paths cannot address.
    return static function (array $fields) use ($key, $expected): bool {
        $message = $fields[$key][0] ?? null;

        return is_string($message) && ($expected instanceof Closure ? $expected($message) : $message === $expected);
    };
}

function saveDraft(string $id, array $body): TestResponse
{
    return test()->withHeaders(fromWebsite())->patchJson("/api/v1/posting/drafts/{$id}", $body);
}

function addPhoto(string $draft, int $bytes, string $type = 'image/jpeg'): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/posting/drafts/{$draft}/photos", ['content_type' => $type, 'bytes' => $bytes]);
}

/** PUTs a file as the browser does: from the website, with no cookie and no CSRF token. */
function putFile(string $url, string $bytes, string $type = 'image/jpeg'): TestResponse
{
    return test()->call('PUT', $url, [], [], [], ['CONTENT_TYPE' => $type, 'HTTP_ACCEPT' => '*/*', 'HTTP_ORIGIN' => 'http://localhost:3000'], $bytes);
}

function confirmPhoto(string $draft, string $photo): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/posting/drafts/{$draft}/photos/{$photo}/uploaded");
}

/** @return array<string, mixed> the photo, once processed */
function uploadPhoto(string $draft, ?string $bytes = null): array
{
    $bytes ??= TestPhotos::jpeg(TestPhotos::image(800, 600));
    $start = addPhoto($draft, strlen($bytes))->assertCreated();
    putFile((string) $start->json('data.upload.url'), $bytes)->assertNoContent();

    return confirmPhoto($draft, (string) $start->json('data.photo.id'))->assertOk()->json('data');
}

function photoRow(string $id): ListingMedia
{
    return ListingMedia::query()->where('public_id', $id)->firstOrFail();
}

function newDraft(string $category = 'cars', string $adType = 'sell'): string
{
    return (string) test()->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', ['category' => $category, 'ad_type' => $adType])->assertCreated()->json('data.id');
}

/** A car draft with every step done: photos, details, place and contact. */
function finishedCar(array $details = [], ?string $photo = null): string
{
    $draft = newDraft();
    uploadPhoto($draft, $photo ?? TestPhotos::jpeg(TestPhotos::noise(1200, 900, random_int(1, 1_000_000))));
    saveDraft($draft, ['details' => carDetails($details)])->assertOk();
    saveDraft($draft, ['place' => ['district' => 'colombo', 'city' => 'angulana'], 'contact' => ['phones' => ['077 123 4567'], 'whatsapp' => true]])->assertOk();

    return $draft;
}

function submitDraft(string $draft): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/posting/drafts/{$draft}/submit");
}

/*
|--------------------------------------------------------------------------
| Risk helpers (K-2-17)
|--------------------------------------------------------------------------
*/

/** A member for two months, with an ad that was live and sold: not a new seller for the risk rules. */
function establishedSeller(): User
{
    $seller = User::factory()->create(['created_at' => now()->subDays(60)]);
    Listing::factory()->create([
        'user_id' => $seller->id, 'title' => 'Honda Fit 2014', 'status' => ListingStatus::Sold,
        'published_at' => now()->subDays(40), 'expires_at' => now()->addDays(20), 'sold_at' => now()->subDays(10),
    ]);

    return $seller;
}

/** An ad of the seller sent for review through the status machine, which the risk rules then read. */
function sentForReview(User $seller, array $state = [], string $category = 'cars'): Listing
{
    $ad = Listing::factory()->in($category)->create(['user_id' => $seller->id, ...$state]);
    app(ListingStateMachine::class)->submit($ad, $seller->id);

    return $ad->refresh();
}

/**
 * An ad of the seller with ready photos of these perceptual hashes, then sent for review, so the
 * risk rules read it with its photos (K-7-07). The hashes are made up: no photo file is needed.
 *
 * @param  list<string>  $hashes  16 hexadecimal digits each
 */
function sentWithPhotos(User $seller, array $hashes, array $state = [], string $category = 'cars'): Listing
{
    $ad = Listing::factory()->in($category)->create(['user_id' => $seller->id, ...$state]);
    foreach ($hashes as $position => $hash) {
        ListingMedia::query()->create([
            'user_id' => $seller->id, 'listing_id' => $ad->id, 'status' => PhotoStatus::Ready, 'upload_type' => 'image/jpeg', 'upload_bytes' => 1000,
            'storage_key' => "photos/{$ad->id}-{$position}.webp", 'thumb_key' => "photos/{$ad->id}-{$position}-thumb.webp", 'phash' => $hash, 'position' => $position,
        ]);
    }
    app(ListingStateMachine::class)->submit($ad, $seller->id);

    return $ad->refresh();
}

/*
|--------------------------------------------------------------------------
| Chat helpers (K-4-01)
|--------------------------------------------------------------------------
*/

/** Acts as another member: the guard remembers the last one between requests in a test. */
function actAs(string $phone): void
{
    app('auth')->forgetGuards();
    signInMemberByCode($phone)->assertOk();
    app('auth')->forgetGuards();
}

function chatAd(User $seller, array $state = []): Listing
{
    return Listing::factory()->create([
        'user_id' => $seller->id, 'title' => 'Toyota Axio 2017', 'status' => ListingStatus::Live,
        'published_at' => now(), 'expires_at' => now()->addDays(60), ...$state,
    ]);
}

function startChat(Listing $ad, string $body): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/conversations', ['ad' => $ad->public_id, 'body' => $body]);
}

function chatSend(string $conversation, string $body): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => $body]);
}

function chatInbox(string $query = ''): TestResponse
{
    return test()->withHeaders(fromWebsite())->getJson('/api/v1/me/conversations'.$query);
}
