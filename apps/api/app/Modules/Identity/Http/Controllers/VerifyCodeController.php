<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\EloquentConsentLedger;
use App\Modules\Identity\Actions\MemberSessions;
use App\Modules\Identity\Actions\OneTimeCodes;
use App\Modules\Identity\Actions\PhoneSignIn;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class VerifyCodeController
{
    /**
     * Signs in with the code sent to a phone.
     *
     * The website (a Sanctum cookie session) is signed in in that session, with a new session id.
     * An app gets a `token` instead: send `device_name`. A first sign-in creates the account
     * (`new`).
     *
     * @unauthenticated
     *
     * @throws ApiException invalid_phone, otp_expired (410), otp_wrong (422, with the tries left), account_closed (403)
     * @throws TooManyAttempts after three wrong codes, for 10 minutes
     */
    public function __invoke(Request $request, OneTimeCodes $codes, PhoneSignIn $signIn, MemberSessions $sessions, EloquentConsentLedger $consents): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'code' => ['required', 'string', 'max:12'],
            // Apps only: a name for the token, shown in the person's list of signed-in devices.
            'device_name' => ['nullable', 'string', 'max:64'],
            // Apps only: the app's own lasting id for this device, so a new device can be recognised.
            'device_id' => ['nullable', 'string', 'max:64'],
        ]);

        $phone = PhoneNumber::parse($data['phone'])
            ?? throw new ApiException('invalid_phone', 'identity::errors.invalid_phone', 422, ['phone' => [__('identity::errors.invalid_phone')]]);

        $channel = $codes->verify($phone, $data['code'], $request);
        ['user' => $user, 'new' => $new] = $signIn($phone, $channel, Locale::current());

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
}
