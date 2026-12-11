<?php

declare(strict_types=1);

namespace App\Shared\Messaging;

/**
 * What happened to one message: handed to the provider or not, at what cost (10 §12: every send
 * is logged with its cost).
 */
final readonly class Delivery
{
    public function __construct(
        public bool $sent,
        public string $provider,
        public ?string $providerRef = null,
        // Cost in minor units of the market's currency (LKR cents), as estimated or reported.
        public int $costMinor = 0,
        // Why it was not sent: provider_error, refused_no_consent, channel_off...
        public ?string $failure = null,
        // The outbound_messages row.
        public ?int $logId = null,
    ) {}
}
