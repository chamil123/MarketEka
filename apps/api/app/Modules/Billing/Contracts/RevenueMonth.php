<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * What the ledger says of one month, in the market's time (K-6-12): amounts in minor units.
 * `sales` is what members paid without its tax; `refunded` what was given back of it.
 */
final readonly class RevenueMonth
{
    public function __construct(
        /** The month, "2026-12". */
        public string $month,
        public int $salesMinor,
        public int $refundedMinor,
        /** Tax collected, less the tax given back with refunds. */
        public int $taxMinor,
        /** What the gateway kept, as the daily check found it. */
        public int $feesMinor,
        public string $currency,
        /** How many payments were confirmed, and how many refunds were given. */
        public int $payments,
        public int $refunds,
    ) {}

    /** What was earned: sales less what was given back. Without tax, before the gateway's fees. */
    public function netMinor(): int
    {
        return $this->salesMinor - $this->refundedMinor;
    }
}
