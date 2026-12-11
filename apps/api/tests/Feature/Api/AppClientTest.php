<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Actions\PushDevices;
use App\Modules\Notifications\Models\PushSubscription;
use App\Shared\Features\Features;
use App\Shared\I18n\Locale;
use Illuminate\Testing\TestResponse;

/**
 * The API as the apps use it (K-4-24, PLT-03; 10 §5): sign in by a code with the device's name and
 * id, get a token, and send it as `Authorization: Bearer` on every request: no cookies, no CSRF
 * token, no Origin. The member's journeys work the same as on the website.
 */

/** Signs in as an app does, and gives its token. */
function appToken(string $phone = '+94771234567', string $deviceId = 'app-1'): string
{
    $response = signInMemberByCode($phone, extra: ['device_name' => 'Marketeka Android 1.0 (Pixel 8)', 'device_id' => $deviceId], website: false)->assertOk();
    expect($response->headers->getCookies())->toBe([]);
    app('auth')->forgetGuards();

    return (string) $response->json('data.token');
}

/** A request as the app sends it. */
function asApp(string $token, string $method, string $uri, array $body = []): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withHeaders(['Origin' => '', 'Referer' => '', 'Authorization' => "Bearer {$token}"])->json($method, "/api/v1{$uri}", $body);
}

it('signs in with a code and gets a token that every member request takes instead of a cookie', function (): void {
    $token = appToken();
    expect($token)->toMatch('/^\d+\|\S{40,}$/');

    asApp($token, 'GET', '/me')->assertOk()->assertJsonPath('data.phone', '077 123 4567');
    asApp($token, 'PATCH', '/me', ['display_name' => 'Nimal Perera'])->assertOk()->assertJsonPath('data.display_name', 'Nimal Perera');
    asApp($token, 'GET', '/me/sessions')->assertOk()
        ->assertJsonPath('data.0.current', true)
        ->assertJsonPath('data.0.kind', 'app')
        ->assertJsonPath('data.0.device', fn (?string $device): bool => str_contains((string) $device, 'Pixel 8'));
    asApp($token, 'GET', '/me/notifications')->assertOk();
    asApp($token, 'GET', '/me/unread')->assertOk();
    asApp($token, 'GET', '/me/notification-settings')->assertOk();

    // Saving an ad and writing to its seller, as on the website.
    $ad = chatAd(User::factory()->create());
    asApp($token, 'PUT', "/me/favourites/{$ad->public_id}")->assertSuccessful();
    asApp($token, 'GET', '/me/favourites/ids')->assertOk()->assertJsonPath('data', [$ad->public_id]);
    $conversation = asApp($token, 'POST', '/conversations', ['ad' => $ad->public_id, 'body' => 'Is it still available?'])->assertCreated()->json('data.id');
    asApp($token, 'GET', '/me/conversations')->assertOk()->assertJsonPath('data.0.id', $conversation);

    // Posting: a draft, as the app's first step.
    $draft = asApp($token, 'POST', '/posting/drafts', ['category' => 'cars', 'ad_type' => 'sell'])->assertCreated()->json('data.id');
    asApp($token, 'GET', "/posting/drafts/{$draft}")->assertOk()->assertJsonPath('data.id', $draft);
});

it('refuses a request without a token, or with one signed out', function (): void {
    $token = appToken();

    app('auth')->forgetGuards();
    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    asApp('1|'.str_repeat('x', 40), 'GET', '/me')->assertUnauthorized();

    asApp($token, 'POST', '/auth/logout')->assertNoContent();
    asApp($token, 'GET', '/me')->assertUnauthorized();
});

it('ends a token left unused for 30 days, as a website session (12 §1.3)', function (): void {
    config(['session.lifetime' => 43_200]); // the default; a local .env may shorten it
    $token = appToken();

    $this->travel(29)->days();
    asApp($token, 'GET', '/me')->assertOk(); // used: the 30 days start again
    $this->travel(29)->days();
    asApp($token, 'GET', '/me')->assertOk();

    $this->travel(31)->days();
    asApp($token, 'GET', '/me')->assertUnauthorized();
});

it('asks the app for a fresh code before a sensitive step, which the token may then take for ten minutes', function (): void {
    $token = appToken();

    asApp($token, 'POST', '/me/data-requests/export')->assertSuccessful();
    $copy = asApp($token, 'GET', '/me/data-requests')->assertOk()->json('data.0.id');
    asApp($token, 'DELETE', '/me')->assertForbidden()->assertJsonPath('error.code', 'reverification_required');

    $this->travel(31)->seconds();
    asApp($token, 'POST', '/me/verify-again')->assertOk();
    asApp($token, 'POST', '/me/verify-again/confirm', ['code' => lastCodeSentTo('+94771234567')])->assertOk();

    expect($copy)->toBeString();
    asApp($token, 'DELETE', '/me')->assertSuccessful();
    // A closed account's devices are signed out: the token goes with them.
    asApp($token, 'GET', '/me')->assertUnauthorized();
});

it('registers the app for alerts once registration is open, and forgets it when the app signs out', function (): void {
    $token = appToken();
    $fcm = 'dQw4w9WgXcQ:APA91bH'.str_repeat('a1B2_c3-', 18);

    asApp($token, 'GET', '/me/push')->assertOk()->assertJsonPath('data.app', false)->assertJsonPath('data.on', false);
    asApp($token, 'PUT', '/me/push/app', ['platform' => 'android', 'token' => $fcm])->assertStatus(503)->assertJsonPath('error.code', 'feature_off');

    app(Features::class)->set('app_push', true, staffMember()->id, 'The Android app is out.');
    asApp($token, 'PUT', '/me/push/app', ['platform' => 'windows', 'token' => $fcm])->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
    asApp($token, 'PUT', '/me/push/app', ['platform' => 'ios', 'token' => 'https://evil.example/push'])->assertUnprocessable()->assertJsonPath('error.code', 'push_unsupported');
    asApp($token, 'PUT', '/me/push/app', ['platform' => 'android', 'token' => $fcm])->assertOk()
        ->assertJsonPath('data.app', true)
        ->assertJsonPath('data.on', true);

    $device = PushSubscription::query()->sole();
    expect($device->kind)->toBe('app')
        ->and($device->platform)->toBe('android')
        ->and($device->endpoint)->toBe($fcm)
        ->and($device->p256dh)->toBeNull();

    // A new token from Firebase replaces the old one; nothing is sent to apps until they exist (K-8-01).
    asApp($token, 'PUT', '/me/push/app', ['platform' => 'android', 'token' => $fcm.'Z'])->assertOk();
    expect(PushSubscription::query()->sole()->endpoint)->toBe($fcm.'Z')
        ->and(app(PushDevices::class)->push((int) User::query()->value('id'), Locale::English, 'New message', 'Hi', '/en/messages'))->toBe(0)
        ->and(PushSubscription::query()->count())->toBe(1);

    asApp($token, 'POST', '/auth/logout')->assertNoContent();
    expect(app(PushDevices::class)->clean())->toBe(1)
        ->and(PushSubscription::query()->count())->toBe(0);
});
