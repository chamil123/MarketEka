<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\AddEmail;
use App\Modules\Identity\Actions\OneTimeCodes;
use App\Modules\Identity\Actions\RemoveSignInMethods;
use App\Modules\Identity\Contracts\EmailAddress;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Shared\Http\ApiException;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The member's email address (K-1-12): add one, or replace theirs, with a code to it. They can then
 * sign in with it, and get notices by email.
 */
final class EmailController
{
    public function __construct(
        private readonly AddEmail $add,
        private readonly RemoveSignInMethods $remove,
    ) {}

    /**
     * Sends a code to the address the member wants to use. It is theirs once the code comes back
     * (POST /me/email/verify). Replacing a verified address needs re-verification first.
     *
     * @throws ApiException invalid_email, email_already_yours (422), reverification_required (403), feature_off, otp_not_sent
     * @throws TooManyAttempts when a limit or the wait between codes says no
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:254'],
        ]);
        $email = self::parse($data['email']);
        $sent = $this->add->sendCode($this->user($request), $email, $request);

        return response()->json([
            'data' => [
                // The address the code went to, as it is kept: lower-cased.
                'email' => $email->address,
                'code_length' => OneTimeCodes::LENGTH,
                // Seconds the code stays valid.
                'expires_in' => $sent['expires_in'],
                // Seconds before another code can be sent.
                'resend_in' => $sent['resend_in'],
            ],
        ]);
    }

    /**
     * Makes the address the member's with the code sent to it. Answers with their account. When it
     * replaces another address, that address is told.
     *
     * @throws ApiException invalid_email, otp_expired (410), otp_wrong (422), email_taken (409: the address is on another account), reverification_required (403)
     * @throws TooManyAttempts after three wrong codes, for 10 minutes
     */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:254'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->add->confirm($this->user($request), self::parse($data['email']), $data['code'], $request);

        return response()->json([
            'data' => new UserResource($user->load(['primaryPhone', 'profile'])),
        ]);
    }

    /**
     * Removes the member's email address: they can no longer sign in with it or with Google, and
     * get no notices by email. A number must stay on the account. They are told on their number
     * and at the old address. Answers with their account.
     *
     * @throws ApiException no_email (404), last_sign_in (409), reverification_required (403)
     */
    public function destroy(Request $request): JsonResponse
    {
        $user = $this->remove->removeEmail($this->user($request));

        return response()->json([
            'data' => new UserResource($user->load(['primaryPhone', 'profile'])),
        ]);
    }

    /**
     * @throws ApiException invalid_email
     */
    private static function parse(string $typed): EmailAddress
    {
        return EmailAddress::parse($typed)
            ?? throw new ApiException('invalid_email', 'identity::errors.invalid_email', 422, ['email' => [__('identity::errors.invalid_email')]]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
