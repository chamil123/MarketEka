<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\OneTimeCodes;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Messaging\Channel;
use App\Shared\Security\BotCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SendCodeController
{
    /**
     * Sends a sign-in code to a Sri Lankan mobile number.
     *
     * By WhatsApp first, and by SMS when WhatsApp fails or `channel` asks for SMS ("Send by SMS
     * instead" after 30 seconds, 09 §6). The answer never says whether the number has an account:
     * a first sign-in creates one. A bot check (Cloudflare Turnstile) comes first.
     *
     * @unauthenticated
     *
     * @throws ApiException invalid_phone, bot_check_failed, feature_off (both channels switched off), otp_not_sent
     * @throws TooManyAttempts too many codes, or too soon after the last one (429 with retry_after)
     */
    public function __invoke(Request $request, OneTimeCodes $codes, BotCheck $bots): JsonResponse
    {
        $data = $request->validate([
            // As the person typed it: 077 123 4567 or +94 77 123 4567.
            'phone' => ['required', 'string', 'max:32'],
            // Ask for SMS instead of WhatsApp.
            'channel' => ['nullable', Rule::enum(Channel::class)->only([Channel::WhatsApp, Channel::Sms])],
            // The token of the Turnstile widget.
            'bot_token' => ['nullable', 'string', 'max:4096'],
        ]);

        $phone = PhoneNumber::parse($data['phone'])
            ?? throw new ApiException('invalid_phone', 'identity::errors.invalid_phone', 422, ['phone' => [__('identity::errors.invalid_phone')]]);
        if (! $bots->passes($data['bot_token'] ?? null, $request->ip())) {
            throw new ApiException('bot_check_failed', 'identity::errors.bot_check_failed', 422, ['bot_token' => [__('identity::errors.bot_check_failed')]]);
        }

        $sent = $codes->send($phone, isset($data['channel']) ? Channel::from($data['channel']) : null, $request, Locale::current());

        return response()->json([
            'data' => [
                // How the code went: whatsapp or sms.
                'channel' => $sent['channel'],
                // The number as it will be shown: 077 123 4567.
                'phone' => $phone->national(),
                'code_length' => OneTimeCodes::LENGTH,
                // Seconds the code stays valid.
                'expires_in' => (int) $sent['expires_in'],
                // Seconds before another code can be sent.
                'resend_in' => (int) $sent['resend_in'],
            ],
        ]);
    }
}
