<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** What a gateway answered to a refund (K-6-11): done with its reference, or refused with its words. */
final readonly class GatewayRefund
{
    public function __construct(
        public bool $done,
        public ?string $reference,
        public string $message,
    ) {}
}
