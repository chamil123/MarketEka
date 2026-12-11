<?php

declare(strict_types=1);

namespace App\Shared\Security;

/**
 * Tells people from bots before an action that costs money or invites abuse (12 §1.3: a bot
 * challenge before the first one-time code). The website sends the token its widget produced.
 */
interface BotCheck
{
    public function passes(?string $token, ?string $ip): bool;
}
