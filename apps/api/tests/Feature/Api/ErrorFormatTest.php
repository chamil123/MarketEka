<?php

declare(strict_types=1);

use App\Shared\Http\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;

/**
 * Every /api failure has the same shape (App\Shared\Http\ApiErrors):
 * { "error": { "code", "message", "request_id", "fields"?, "retry_after"? } }.
 */
beforeEach(function (): void {
    Route::middleware('api')->prefix('api/v1/__test')->group(function (): void {
        Route::post('validate', fn (Request $request) => $request->validate(['phone' => ['required', 'string']]));
        Route::get('explode', fn () => throw new RuntimeException('secret detail'));
        Route::get('domain', fn () => throw new ApiException('otp_expired', 'errors.session_expired', 410));
        Route::get('unavailable', fn () => throw new ApiException('search_unavailable', 'errors.session_expired', 503));
        Route::get('throttled', fn () => 'ok')->middleware('throttle:1,1');
    });
});

it('returns the standard shape for an unknown endpoint', function (): void {
    $response = $this->getJson('/api/v1/no-such-thing');

    $response->assertNotFound()
        ->assertExactJsonStructure(['error' => ['code', 'message', 'request_id']])
        ->assertJsonPath('error.code', 'not_found')
        ->assertJsonPath('error.message', 'We could not find what you were looking for.');

    expect($response->json('error.request_id'))->toBe($response->headers->get('X-Request-Id'));
});

it('says unauthenticated when a signed-in endpoint is called without a session', function (): void {
    $this->getJson('/api/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('error.code', 'unauthenticated')
        ->assertJsonPath('error.message', 'Please sign in to continue.');
});

it('says method_not_allowed for the wrong verb', function (): void {
    $this->deleteJson('/api/v1/meta')
        ->assertStatus(405)
        ->assertJsonPath('error.code', 'method_not_allowed');
});

it('lists validation errors per field', function (): void {
    $this->postJson('/api/v1/__test/validate', [])
        ->assertUnprocessable()
        ->assertExactJsonStructure(['error' => ['code', 'message', 'request_id', 'fields' => ['phone']]])
        ->assertJsonPath('error.code', 'validation_failed');
});

it('hides internal details of a server error', function (): void {
    config(['app.debug' => false]);

    $response = $this->getJson('/api/v1/__test/explode');

    $response->assertStatus(500)
        ->assertExactJsonStructure(['error' => ['code', 'message', 'request_id']])
        ->assertJsonPath('error.code', 'server_error');
    expect($response->getContent())->not->toContain('secret detail');
});

it('shows exception details of a server error only in debug mode', function (): void {
    config(['app.debug' => true]);

    $this->getJson('/api/v1/__test/explode')
        ->assertStatus(500)
        ->assertJsonPath('error.debug.message', 'secret detail');
});

it('passes on a module\'s own error code and status', function (): void {
    $this->getJson('/api/v1/__test/domain')
        ->assertStatus(410)
        ->assertJsonPath('error.code', 'otp_expired')
        ->assertJsonPath('error.message', 'Your session has expired. Please refresh the page.');
});

it('does not log a module\'s own answer under 500, and still logs a failure', function (): void {
    Exceptions::fake();

    $this->getJson('/api/v1/__test/domain')->assertStatus(410);
    $this->getJson('/api/v1/__test/unavailable')->assertStatus(503);
    $this->getJson('/api/v1/__test/explode')->assertStatus(500);

    Exceptions::assertNotReported(fn (ApiException $e): bool => $e->status === 410);
    Exceptions::assertReported(fn (ApiException $e): bool => $e->status === 503);
    Exceptions::assertReported(RuntimeException::class);
});

it('tells the client how long to wait when rate-limited', function (): void {
    $this->getJson('/api/v1/__test/throttled')->assertOk();

    $response = $this->getJson('/api/v1/__test/throttled');

    $response->assertTooManyRequests()->assertJsonPath('error.code', 'too_many_requests');
    expect($response->json('error.retry_after'))->toBeInt()->toBeGreaterThan(0);
});

it('answers in Sinhala or Tamil when the request asks for it', function (string $header, string $value, string $locale, string $message): void {
    $this->getJson('/api/v1/no-such-thing', [$header => $value])
        ->assertNotFound()
        ->assertHeader('Content-Language', $locale)
        ->assertJsonPath('error.message', $message);
})->with([
    'Accept-Language si-LK' => ['Accept-Language', 'si-LK,si;q=0.9,en;q=0.5', 'si', 'ඔබ සොයන දෙය අපට සොයා ගත නොහැකි විය.'],
    'Accept-Language ta' => ['Accept-Language', 'ta', 'ta', 'நீங்கள் தேடியதை எங்களால் கண்டுபிடிக்க முடியவில்லை.'],
    'X-Locale wins over Accept-Language' => ['X-Locale', 'si', 'si', 'ඔබ සොයන දෙය අපට සොයා ගත නොහැකි විය.'],
    'unsupported language falls back to English' => ['Accept-Language', 'fr-FR', 'en', 'We could not find what you were looking for.'],
]);

it('sends Sinhala and Tamil as UTF-8, not as \u escapes', function (): void {
    $body = $this->getJson('/api/v1/no-such-thing', ['X-Locale' => 'si'])->getContent();

    expect($body)->toContain('ඔබ සොයන දෙය')->not->toContain('\u0d');
});

it('keeps a well-formed request id sent by the caller, and replaces a malformed one', function (): void {
    $this->getJson('/api/v1/meta', ['X-Request-Id' => 'next-render-0001'])
        ->assertHeader('X-Request-Id', 'next-render-0001');

    $response = $this->getJson('/api/v1/meta', ['X-Request-Id' => 'bad id with spaces']);
    expect($response->headers->get('X-Request-Id'))->not->toBe('bad id with spaces')->toHaveLength(26);
});

it('has every error message in all three languages', function (): void {
    $keys = array_keys(require lang_path('en/errors.php'));

    foreach (['si', 'ta'] as $locale) {
        expect(array_keys(require lang_path("{$locale}/errors.php")))->toBe($keys, "lang/{$locale}/errors.php keys differ from English");
    }
});
