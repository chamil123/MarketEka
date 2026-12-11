<?php

declare(strict_types=1);

namespace App\Shared\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile's server-side check. Fails closed: no secret, no token, or no answer from
 * Cloudflare means no.
 */
final class TurnstileBotCheck implements BotCheck
{
    public function passes(?string $token, ?string $ip): bool
    {
        $secret = config('security.turnstile.secret');
        if (! is_string($secret) || $secret === '' || $token === null || $token === '') {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post((string) config('security.turnstile.verify_url'), array_filter([
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $ip,
            ]));

            return $response->successful() && $response->json('success') === true;
        } catch (Throwable $e) {
            Log::warning('Turnstile check failed', ['error' => $e->getMessage()]);

            return false;
        }
    }
}
