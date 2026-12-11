<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * A payment as a gateway reported it, after its signature was checked (K-6-03), or as its records
 * show it (reconciliation, K-6-04). The amount is compared with the order before anything is
 * delivered.
 */
final readonly class GatewayPayment
{
    /**
     * @param  array<string, mixed>  $raw  the callback as received, without card data (a hosted checkout sends only a masked number, which is removed)
     */
    public function __construct(
        public string $orderPublicId,
        public string $reference,
        public GatewayOutcome $outcome,
        public int $amountMinor,
        public string $currency,
        public ?string $method,
        public array $raw,
        /** What the gateway kept, when it says (its records do; a callback does not). */
        public ?int $feeMinor = null,
    ) {}

    public function paid(): bool
    {
        return $this->outcome === GatewayOutcome::Paid;
    }
}
