<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\EloquentConsentLedger;
use App\Modules\Identity\Actions\EmailSignIn;
use App\Modules\Identity\Actions\MemberSessions;
use App\Modules\Identity\Actions\OneTimeCodes;
use App\Modules\Identity\Contracts\EmailAddress;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Security\BotCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sign-in by a code to an email address (ACC-03, K-1-12): for people without a Sri Lankan mobile
 * number, such as owners abroad (06 §3, persona "Dilani in Melbourne"). The same rules as codes
 * to a phone; the code is typed on the site, never followed as a link (BR11).
 */
final class EmailSignInController
{
    /**
     * Sends a sign-in code to an email address.
     *
     * The answer never says whether the address has an account: a first sign-in creates one. A bot
     * check (Cloudflare Turnstile) comes first.
     *
     * @unauthenticated
     *
     * @throws ApiException invalid_email, bot_check_failed, feature_off (codes by email switched off), otp_not_sent
     * @throws TooManyAttempts too many codes, or too soon after the last one (429 with retry_after)
     */
    public function send(Request $request, OneTimeCodes $codes, BotCheck $bots): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:254'],
            // The token of the Turnstile widget.
            'bot_token' => ['nullable', 'string', 'max:4096'],
        ]);

        $email = self::address($data['email']);
        if (! $bots->passes($data['bot_token'] ?? null, $request->ip())) {
            throw new ApiException('bot_check_failed', 'identity::errors.bot_check_failed', 422, ['bot_token' => [__('identity::errors.bot_check_failed')]]);
        }

        $sent = $codes->sendEmail($email, $request, Locale::current());

        return response()->json([
            'data' => [
                // The address the code went to, as it is kept: lower-cased.
                'email' => $email->address,
                'code_length' => OneTimeCodes::LENGTH,
                // Seconds the code stays valid.
                'expires_in' => (int) $sent['expires_in'],
                // Seconds before another code can be sent.
                'resend_in' => (int) $sent['resend_in'],
            ],
        ]);
    }

    /**
     * Signs in with the code sent to an email address.
     *
     * As with a phone: the website is signed in in its session, with a new session id; an app gets
     * a `token` (send `device_name`). A first sign-in creates the account (`new`), which has no
     * phone yet: categories that need one ask for it when posting.
     *
     * @unauthenticated
     *
     * @throws ApiException invalid_email, otp_expired (410), otp_wrong (422, with the tries left), account_closed (403)
     * @throws TooManyAttempts after three wrong codes, for 10 minutes
     */
    public function verify(Request $request, OneTimeCodes $codes, EmailSignIn $signIn, MemberSessions $sessions, EloquentConsentLedger $consents): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:254'],
            'code' => ['required', 'string', 'max:12'],
            // Apps only: a name for the token, shown in the person's list of signed-in devices.
            'device_name' => ['nullable', 'string', 'max:64'],
            // Apps only: the app's own lasting id for this device, so a new device can be recognised.
            'device_id' => ['nullable', 'string', 'max:64'],
        ]);

        $email = self::address($data['email']);
        $codes->verifyEmail($email, $data['code'], $request);
        ['user' => $user, 'new' => $new] = $signIn($email, Locale::current());
        $token = $sessions->signIn($user, $request, $new, $data['device_name'] ?? null, $data['device_id'] ?? null);

        return response()->json([
            'data' => [
                'user' => new UserResource($user->load(['primaryPhone', 'profile'])),
                // True when this sign-in created the account.
                'new' => $new,
                // For apps: the bearer token. Null for the website, which uses its session cookie.
                'token' => $token,
                // Documents the member must accept before posting or chatting: show them now.
                // Empty when everything in force is accepted.
                'pending_documents' => $consents->pending($user->id),
            ],
        ]);
    }

    /**
     * @throws ApiException invalid_email
     */
    private static function address(string $typed): EmailAddress
    {
        return EmailAddress::parse($typed)
            ?? throw new ApiException('invalid_email', 'identity::errors.invalid_email', 422, ['email' => [__('identity::errors.invalid_email')]]);
    }
}
