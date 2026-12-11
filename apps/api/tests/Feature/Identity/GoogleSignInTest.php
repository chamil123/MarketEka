<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\GoogleSignIn;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Shared\Audit\AuditEntry;
use App\Shared\Features\Features;
use Illuminate\Http\Client\Request as GoogleRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * Sign in with Google (K-1-12, ACC-02): the authorization-code flow with PKCE for the website,
 * behind the google_sign_in flag. Google's token endpoint is faked; the ID token it answers with
 * carries the claims each test needs.
 */
const GOOGLE_CLIENT = 'client-123.apps.googleusercontent.com';

beforeEach(function (): void {
    config(['services.google.client_id' => GOOGLE_CLIENT, 'services.google.client_secret' => 'google-secret']);
    app(Features::class)->set('google_sign_in', true, 1, 'Testing sign-in with Google');

    // Google's token endpoint answers with whatever the test set last (googleAnswers()).
    $GLOBALS['googleAnswer'] = [['error' => 'invalid_grant'], 400];
    Http::fake([GoogleSignIn::TOKEN_URL => fn () => Http::response(...$GLOBALS['googleAnswer'])]);
});

function base64url(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

/**
 * Starts from the website and returns what Google's page was asked for (state, nonce, challenge, ...).
 *
 * @return array<string, string>
 */
function startGoogle(?string $next = '/si/post', string $locale = 'si'): array
{
    $url = (string) test()->withHeaders(fromWebsite(['X-Locale' => $locale]))
        ->postJson('/api/v1/auth/google/start', ['next' => $next])->assertOk()->json('data.url');
    expect($url)->toStartWith(GoogleSignIn::AUTHORIZE_URL.'?');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return $query;
}

/**
 * Google answers the code with an ID token holding these claims (and the right ones by default).
 *
 * @param  array<string, mixed>  $claims
 */
function googleAnswers(array $claims, string $nonce, int $status = 200): void
{
    $claims = [
        'iss' => 'https://accounts.google.com', 'aud' => GOOGLE_CLIENT, 'sub' => '1098765432101234567890',
        'email' => 'dilani.perera@gmail.com', 'email_verified' => true, 'exp' => now()->addHour()->getTimestamp(), 'nonce' => $nonce,
        ...$claims,
    ];
    $token = base64url('{"alg":"RS256","kid":"test"}').'.'.base64url((string) json_encode($claims)).'.'.base64url('signature');
    $GLOBALS['googleAnswer'] = [$status === 200 ? ['id_token' => $token, 'access_token' => 'unused'] : ['error' => 'invalid_grant'], $status];
}

function finishGoogle(string $state, string $code = 'google-code'): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/auth/google', ['code' => $code, 'state' => $state]);
}

it('answers feature_off while the flag is off or the client is not set', function (): void {
    app(Features::class)->set('google_sign_in', false, 1, 'Not launched yet, turned off');
    $this->withHeaders(fromWebsite())->postJson('/api/v1/auth/google/start')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');

    app(Features::class)->set('google_sign_in', true, 1, 'Testing sign-in with Google');
    config(['services.google.client_secret' => '']);
    $this->withHeaders(fromWebsite())->postJson('/api/v1/auth/google/start')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('signs a new person in with Google, asking only for their address, with PKCE and a nonce', function (): void {
    $asked = startGoogle();
    expect($asked)->toMatchArray([
        'client_id' => GOOGLE_CLIENT,
        'redirect_uri' => 'http://localhost:3000/si/sign-in/google',
        'response_type' => 'code',
        'scope' => 'openid email',
        'code_challenge_method' => 'S256',
        'hl' => 'si',
    ]);

    googleAnswers([], $asked['nonce']);
    $response = finishGoogle($asked['state'])->assertOk();

    expect($response->json('data.new'))->toBeTrue()
        ->and($response->json('data.next'))->toBe('/si/post')
        ->and($response->json('data.user.email'))->toBe('dilani.perera@gmail.com')
        ->and($response->json('data.user.phone'))->toBeNull()
        ->and($response->json('data.user.locale'))->toBe('si')
        ->and(UserIdentity::query()->sole()->only(['provider', 'provider_uid']))->toBe(['provider' => 'google', 'provider_uid' => '1098765432101234567890'])
        ->and(AuditEntry::query()->where('action', 'identity.member.created')->sole()->after)->toBe(['verified_via' => 'google']);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertOk();

    // The code went to Google with the secret and the verifier behind the challenge.
    Http::assertSent(fn (GoogleRequest $request): bool => $request['client_secret'] === 'google-secret'
        && $request['redirect_uri'] === 'http://localhost:3000/si/sign-in/google'
        && base64url(hash('sha256', (string) $request['code_verifier'], true)) === $asked['code_challenge']);
});

it('signs the same Google account into the same member, even after the address changed', function (): void {
    $asked = startGoogle();
    googleAnswers([], $asked['nonce']);
    finishGoogle($asked['state'])->assertOk();

    $asked = startGoogle();
    googleAnswers(['email' => 'dilani@newmail.example'], $asked['nonce']);
    finishGoogle($asked['state'])->assertOk()->assertJsonPath('data.new', false)->assertJsonPath('data.user.email', 'dilani.perera@gmail.com');
    expect(User::query()->count())->toBe(1);
});

it('refuses an answer for another browser, a second use, a refused code, and an ID token not for us', function (): void {
    $asked = startGoogle();
    googleAnswers([], $asked['nonce']);
    finishGoogle('someone-elses-state')->assertUnprocessable()->assertJsonPath('error.code', 'google_failed');
    // The state was used up by that try.
    finishGoogle($asked['state'])->assertUnprocessable()->assertJsonPath('error.code', 'google_failed');

    $asked = startGoogle();
    googleAnswers([], $asked['nonce'], 400);
    finishGoogle($asked['state'])->assertUnprocessable()->assertJsonPath('error.code', 'google_failed');

    foreach ([['aud' => 'another-client'], ['iss' => 'https://evil.example'], ['exp' => now()->subMinute()->getTimestamp()], ['nonce' => 'replayed'], ['email_verified' => false]] as $claims) {
        $asked = startGoogle();
        googleAnswers($claims, $asked['nonce']);
        finishGoogle($asked['state'])->assertUnprocessable()->assertJsonPath('error.code', 'google_failed');
    }

    $asked = startGoogle();
    $this->travel(11)->minutes();
    googleAnswers([], $asked['nonce']);
    finishGoogle($asked['state'])->assertUnprocessable();

    expect(User::query()->count())->toBe(0);
});

it('joins a Gmail address to its member, but not an address Google does not provide', function (): void {
    $gmail = User::factory()->withPhone()->create(['email' => 'nimal@gmail.com', 'email_verified_at' => now()]);
    User::factory()->create(['email' => 'owner@family.example', 'email_verified_at' => now()]);

    $asked = startGoogle();
    googleAnswers(['sub' => '111', 'email' => 'Nimal@gmail.com'], $asked['nonce']);
    finishGoogle($asked['state'])->assertOk()->assertJsonPath('data.new', false)->assertJsonPath('data.user.id', $gmail->public_id);

    // A Workspace account of the address's own domain is Google's to vouch for.
    User::factory()->create(['email' => 'sales@shop.example', 'email_verified_at' => now()]);
    $asked = startGoogle();
    googleAnswers(['sub' => '333', 'email' => 'sales@shop.example', 'hd' => 'shop.example'], $asked['nonce']);
    finishGoogle($asked['state'])->assertOk()->assertJsonPath('data.new', false);

    // Any other address may have changed hands since Google checked it.
    $asked = startGoogle();
    googleAnswers(['sub' => '222', 'email' => 'owner@family.example'], $asked['nonce']);
    finishGoogle($asked['state'])->assertStatus(409)->assertJsonPath('error.code', 'google_email_taken');
    expect(UserIdentity::query()->where('provider', 'google')->pluck('provider_uid')->sort()->values()->all())->toBe(['111', '333']);
});

it('keeps a closed account closed', function (): void {
    User::factory()->suspended()->create(['email' => 'dilani.perera@gmail.com', 'email_verified_at' => now()]);

    $asked = startGoogle();
    googleAnswers([], $asked['nonce']);
    finishGoogle($asked['state'])->assertForbidden()->assertJsonPath('error.code', 'account_closed');
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertUnauthorized();
});
