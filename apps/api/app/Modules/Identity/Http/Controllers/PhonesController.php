<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\AddPhone;
use App\Modules\Identity\Actions\EloquentMembers;
use App\Modules\Identity\Actions\OneTimeCodes;
use App\Modules\Identity\Actions\RemoveSignInMethods;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Shared\Http\ApiException;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Messaging\Channel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PhonesController
{
    public function __construct(
        private readonly AddPhone $add,
        private readonly RemoveSignInMethods $remove,
    ) {}

    /**
     * The member's verified numbers, the one they sign in with first. Only these can go on their ads (BR5).
     */
    public function index(Request $request): JsonResponse
    {
        return $this->list($this->user($request));
    }

    /**
     * Sends a code to a number the member wants to add (K-2-07). The number is added once the
     * code comes back (POST /me/phones/verify).
     *
     * @throws ApiException invalid_phone, phone_already_yours (422), phone_limit (409), feature_off, otp_not_sent
     * @throws TooManyAttempts when a limit or the wait between codes says no
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            // As the person typed it: 077 123 4567.
            'phone' => ['required', 'string', 'max:32'],
            // Ask for SMS instead of WhatsApp.
            'channel' => ['nullable', Rule::in([Channel::WhatsApp->value, Channel::Sms->value])],
        ]);
        $phone = self::parse((string) $data['phone']);
        $sent = $this->add->sendCode($this->user($request), $phone, Channel::tryFrom((string) ($data['channel'] ?? '')), $request);

        return response()->json([
            'data' => [
                // How the code went: whatsapp or sms.
                'channel' => $sent['channel']->value,
                'phone' => $phone->national(),
                'code_length' => OneTimeCodes::LENGTH,
                'expires_in' => $sent['expires_in'],
                'resend_in' => $sent['resend_in'],
            ],
        ]);
    }

    /**
     * Adds the number with the code sent to it. Answers with all the member's numbers.
     *
     * @throws ApiException otp_expired (410), otp_wrong (422), phone_taken (409: the number is on another account)
     * @throws TooManyAttempts after three wrong codes, for 10 minutes
     */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->user($request);
        $this->add->confirm($user, self::parse((string) $data['phone']), (string) $data['code'], $request);

        return $this->list($user);
    }

    /**
     * Takes a number off the member's account. It can no longer sign in, it leaves their ads, and
     * another account may then add it. The member keeps at least one way to sign in: another
     * number or a verified email address. They are told on the number and on their email.
     * Answers with the numbers left.
     *
     * @throws ApiException invalid_phone (422), phone_not_found (404), last_sign_in (409), reverification_required (403)
     */
    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
        ]);
        $user = $this->user($request);
        $this->remove->removePhone($user, self::parse((string) $data['phone']));

        return $this->list($user);
    }

    private function list(User $user): JsonResponse
    {
        return response()->json([
            /** @var list<array{number: string, primary: bool, verified_at: string|null}> The numbers, the one they sign in with first: "number" as people write it (077 123 4567). */
            'data' => array_map(static fn (UserPhone $phone): array => [
                // As people write it: 077 123 4567.
                'number' => (string) PhoneNumber::parse($phone->e164)?->national(),
                // The number the member signs in with first and is shown on their account.
                'primary' => (bool) $phone->is_primary,
                'verified_at' => $phone->verified_at?->toIso8601ZuluString(),
            ], EloquentMembers::verifiedPhones($user->id)),
        ]);
    }

    private static function parse(string $typed): PhoneNumber
    {
        return PhoneNumber::parse($typed)
            ?? throw new ApiException('invalid_phone', 'identity::errors.invalid_phone', 422, ['phone' => [__('identity::errors.invalid_phone')]]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
