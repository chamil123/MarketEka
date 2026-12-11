<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\MemberSessions;
use App\Modules\Identity\Actions\OneTimeCodes;
use App\Modules\Identity\Contracts\EmailAddress;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Messaging\Channel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Re-verification before a sensitive change (TRS-11, 12 §1.3): a fresh code to the member's
 * verified phone, or to their verified email when they have no phone (members abroad, K-1-12).
 * After it, this device may make sensitive changes (phone number, email, deleting the account)
 * for a few minutes; routes that need it answer 403 reverification_required.
 */
final class ReverifyController
{
    public function __construct(
        private readonly OneTimeCodes $codes,
        private readonly MemberSessions $sessions,
    ) {}

    /**
     * Sends a code to the member's own verified phone, or else their verified email, to confirm it is them.
     *
     * @throws TooManyAttempts when a limit or the wait between codes says no
     * @throws ApiException no_phone (409: neither a verified phone nor a verified email), feature_off, otp_not_sent
     */
    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            // Ask for SMS instead of WhatsApp (when the code goes to a phone).
            'channel' => ['nullable', Rule::in([Channel::WhatsApp->value, Channel::Sms->value])],
        ]);
        [$phone, $email] = $this->destination($this->user($request));

        $sent = $phone !== null
            ? $this->codes->send($phone, Channel::tryFrom((string) ($data['channel'] ?? '')), $request, Locale::current(), OneTimeCodes::REVERIFY)
            : $this->codes->sendEmail($email, $request, Locale::current(), OneTimeCodes::REVERIFY);

        return response()->json([
            'data' => [
                // How the code went: whatsapp, sms or email.
                'channel' => $sent['channel']->value,
                // The number it went to, as people write it (077 123 4567); null when it went by email.
                'phone' => $phone?->national(),
                // The address it went to, when it went by email; null otherwise.
                'email' => $email?->address,
                'code_length' => OneTimeCodes::LENGTH,
                // Seconds the code stays valid.
                'expires_in' => $sent['expires_in'],
                // Seconds before another code can be sent.
                'resend_in' => $sent['resend_in'],
            ],
        ]);
    }

    /**
     * Checks the code. This device may then make sensitive changes until `verified_until`.
     *
     * @throws ApiException otp_expired (410), otp_wrong (422, with the tries left), no_phone (409)
     * @throws TooManyAttempts after three wrong codes, for 10 minutes
     */
    public function confirm(Request $request, AuditLog $audit): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ]);
        $user = $this->user($request);
        [$phone, $email] = $this->destination($user);

        if ($phone !== null) {
            $this->codes->verify($phone, $data['code'], $request, OneTimeCodes::REVERIFY);
        } else {
            $this->codes->verifyEmail($email, $data['code'], $request, OneTimeCodes::REVERIFY);
        }
        $session = $this->sessions->current($request);
        if ($session !== null) {
            $this->sessions->markReverified($session);
        }
        $audit->record('identity.member.reverified', 'user', $user->id, after: ['by' => $phone !== null ? 'phone' : 'email'], actor: Actor::user($user->id));

        return response()->json([
            'data' => [
                // Sensitive changes are allowed on this device until then (UTC).
                'verified_until' => now()->addMinutes((int) config('members.reverify_minutes'))->toIso8601ZuluString(),
            ],
        ]);
    }

    /**
     * Where the code goes: the verified phone, or else the verified email.
     *
     * @return array{0: PhoneNumber, 1: null}|array{0: null, 1: EmailAddress}
     *
     * @throws ApiException no_phone
     */
    private function destination(User $user): array
    {
        $phone = $user->phoneNumber();
        if ($phone !== null) {
            return [$phone, null];
        }
        $email = $user->email !== null && $user->email_verified_at !== null ? EmailAddress::parse($user->email) : null;

        return $email !== null ? [null, $email] : throw new ApiException('no_phone', 'identity::errors.no_phone', 409);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
