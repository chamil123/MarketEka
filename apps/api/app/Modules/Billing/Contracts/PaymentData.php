<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** A payment of an order (K-6-02, K-6-03), for staff: with the state of a refund asked for it (K-6-11). */
final readonly class PaymentData
{
    public function __construct(
        public int $id,
        public string $gateway,
        public string $reference,
        public ?string $method,
        public int $amountMinor,
        public string $currency,
        /** confirmed, failed or mismatch */
        public string $status,
        public ?int $feeMinor,
        public CarbonImmutable $createdAt,
        /** the latest refund's status: requested, refunded, failed or rejected; null when none was asked for */
        public ?string $refund,
        /** what was given back of it so far: a payment can be refunded in parts */
        public int $refundedMinor = 0,
    ) {}

    /** Confirmed, something left to give back, and no refund waiting for a decision. */
    public function refundable(): bool
    {
        return in_array($this->status, ['confirmed', 'mismatch'], true) && ! in_array($this->refund, ['requested', 'failed'], true) && $this->left() > 0;
    }

    /** What is left of it to give back. */
    public function left(): int
    {
        return max(0, $this->amountMinor - $this->refundedMinor);
    }
}
