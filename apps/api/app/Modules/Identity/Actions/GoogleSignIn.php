<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\EmailAddress;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Sign in with Google (ACC-02, K-1-12), for the website, behind the `google_sign_in` flag.
 *
 * OpenID Connect's authorization-code flow with PKCE, with no script of Google's on our pages:
 *
 *   1. start(): a state, a PKCE verifier and a nonce go into the visitor's session, and the website
 *      sends the browser to Google;
 *   2. Google sends the browser back to the website's /{lang}/sign-in/google with a code;
 *   3. finish(): the website hands the code and the state over; the state must be this session's,
 *      within 10 minutes, once. The API exchanges the code with Google directly, over HTTPS, with
 *      the client secret and the verifier. The ID token in that answer comes straight from Google,
 *      so its claims are checked (issuer, audience, expiry, nonce) without checking its signature,
 *      as Google's OpenID Connect guide allows for this flow [A].
 *
 * Who it signs in:
 *
 *   - the member who used this Google account before;
 *   - else the member whose verified email is Google's verified address, when Google is the
 *     address's own provider (gmail.com, or a Workspace domain, `hd`). Another address may have
 *     changed hands since Google checked it, so it is not trusted to open an existing account:
 *     google_email_taken asks for a code to the address instead [A];
 *   - else a new member, with Google's verified address. No address: no sign-in [A].
 *
 * Only `openid email` is asked for: not the person's name or photo [A]. Apps sign in with
 * Google when they exist (K-8), with their own flow.
 */
final class GoogleSignIn
{
    public const string AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const string SESSION_KEY = 'identity.google_sign_in';

    private const array ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    /** Addresses Google itself provides: Google's verification of them stays true. */
    private const array GOOGLE_DOMAINS = ['gmail.com', 'googlemail.com'];

    /** Minutes the person has to finish at Google. */
    private const int MINUTES = 10;

    public function __construct(
        private readonly EmailSignIn $emailSignIn,
        private readonly AuditLog $audit,
    ) {}

    /** The client id and secret are set (GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET). */
    public static function configured(): bool
    {
        return trim((string) config('services.google.client_id')) !== '' && trim((string) config('services.google.client_secret')) !== '';
    }

    /** Where Google sends the browser back: the website's page in the person's language. */
    public static function redirectUri(Locale $locale): string
    {
        return config('website.url').'/'.$locale->value.'/sign-in/google';
    }

    /**
     * Google's sign-in page for this visitor, with what is needed to check its answer kept in their session.
     *
     * @param  string|null  $next  the website's path to return to afterwards
     *
     * @throws ApiException feature_off (no client id or secret), google_failed (no session: not the website)
     */
    public function start(Request $request, Locale $locale, ?string $next): string
    {
        if (! self::configured()) {
            throw new ApiException('feature_off', 'errors.feature_off', 503);
        }
        if (! $request->hasSession()) {
            throw self::failed('no_session');
        }

        $state = Str::random(40);
        $verifier = Str::random(64);
        $nonce = Str::random(32);
        $request->session()->put(self::SESSION_KEY, [
            'state' => $state,
            'verifier' => $verifier,
            'nonce' => $nonce,
            'locale' => $locale->value,
            'next' => $next,
            'until' => now()->addMinutes(self::MINUTES)->getTimestamp(),
        ]);

        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => (string) config('services.google.client_id'),
            'redirect_uri' => self::redirectUri($locale),
            'response_type' => 'code',
            'scope' => 'openid email',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
            'hl' => $locale->value,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Google's answer, handed over by the website.
     *
     * @return array{user: User, new: bool, next: string|null}
     *
     * @throws ApiException google_failed (422), google_email_taken (409), account_closed (403), feature_off
     */
    public function finish(Request $request, string $code, string $state): array
    {
        if (! self::configured()) {
            throw new ApiException('feature_off', 'errors.feature_off', 503);
        }
        // Once only, whatever happens next.
        $pending = $request->hasSession() ? $request->session()->pull(self::SESSION_KEY) : null;
        if (! is_array($pending) || (int) ($pending['until'] ?? 0) < now()->getTimestamp() || ! hash_equals((string) ($pending['state'] ?? ''), $state)) {
            throw self::failed('state');
        }
        $locale = Locale::tryFrom((string) ($pending['locale'] ?? '')) ?? Locale::English;
        $next = isset($pending['next']) && is_string($pending['next']) ? $pending['next'] : null;

        $claims = $this->exchange($code, (string) $pending['verifier'], $locale);
        if ($claims === null || ! self::valid($claims, (string) $pending['nonce'])) {
            throw self::failed('id_token');
        }
        $identity = ['provider' => 'google', 'uid' => (string) $claims['sub']];

        // A Google account used here before: its member.
        $known = UserIdentity::query()->where('provider', 'google')->where('provider_uid', $identity['uid'])->value('user_id');
        if ($known !== null) {
            $user = User::query()->withTrashed()->findOrFail((int) $known);

            return ['user' => EmailSignIn::signedIn($this->audit, $user, 'google', $identity), 'new' => false, 'next' => $next];
        }

        $email = ($claims['email_verified'] ?? false) === true ? EmailAddress::parse((string) ($claims['email'] ?? '')) : null;
        if ($email === null) {
            throw self::failed('no_verified_email');
        }
        $taken = User::query()->withTrashed()->where('email', $email->address)->exists();
        if ($taken && ! self::googleOwns($email, $claims)) {
            throw new ApiException('google_email_taken', 'identity::errors.google_email_taken', 409);
        }

        ['user' => $user, 'new' => $new] = ($this->emailSignIn)($email, $locale, 'google', $identity);

        return ['user' => $user, 'new' => $new, 'next' => $next];
    }

    /**
     * The claims of the ID token Google answers the code with, or null when Google says no.
     *
     * @return array<string, mixed>|null
     */
    private function exchange(string $code, string $verifier, Locale $locale): ?array
    {
        try {
            $response = Http::asForm()->acceptJson()->timeout(10)->post(self::TOKEN_URL, [
                'code' => $code,
                'client_id' => (string) config('services.google.client_id'),
                'client_secret' => (string) config('services.google.client_secret'),
                'redirect_uri' => self::redirectUri($locale),
                'grant_type' => 'authorization_code',
                'code_verifier' => $verifier,
            ]);
        } catch (ConnectionException) {
            Log::warning('Google sign-in: Google could not be reached');

            return null;
        }
        if (! $response->successful()) {
            Log::warning('Google sign-in: the code was refused', ['status' => $response->status(), 'error' => $response->json('error')]);

            return null;
        }

        $parts = explode('.', (string) $response->json('id_token'));
        if (count($parts) !== 3) {
            return null;
        }
        $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);

        return is_array($claims) ? $claims : null;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private static function valid(array $claims, string $nonce): bool
    {
        $clientId = (string) config('services.google.client_id');
        $audience = $claims['aud'] ?? null;
        $forUs = is_string($audience)
            ? $audience === $clientId
            : is_array($audience) && in_array($clientId, $audience, true) && ($claims['azp'] ?? null) === $clientId;

        return $forUs
            && in_array($claims['iss'] ?? null, self::ISSUERS, true)
            && (int) ($claims['exp'] ?? 0) > now()->getTimestamp()
            && hash_equals($nonce, (string) ($claims['nonce'] ?? ''))
            && is_string($claims['sub'] ?? null) && $claims['sub'] !== '';
    }

    /**
     * Google provides this address itself, so its word on it holds today.
     *
     * @param  array<string, mixed>  $claims
     */
    private static function googleOwns(EmailAddress $email, array $claims): bool
    {
        $hostedDomain = mb_strtolower((string) ($claims['hd'] ?? ''));

        return in_array($email->domain(), self::GOOGLE_DOMAINS, true) || ($hostedDomain !== '' && $hostedDomain === $email->domain());
    }

    private static function failed(string $why): ApiException
    {
        Log::info('Google sign-in did not complete', ['why' => $why]);

        return new ApiException('google_failed', 'identity::errors.google_failed', 422);
    }
}
