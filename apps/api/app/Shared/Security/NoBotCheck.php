<?php

declare(strict_types=1);

namespace App\Shared\Security;

/** Lets everyone through: local work and tests only (BOT_CHECK=none), never in production. */
final class NoBotCheck implements BotCheck
{
    public function passes(?string $token, ?string $ip): bool
    {
        return true;
    }
}
