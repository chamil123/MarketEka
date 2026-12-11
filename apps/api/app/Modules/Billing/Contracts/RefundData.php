<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/**
 * A refund (K-6-11), asked for by one staff member and decided by another; or given back by the
 * fair-delivery rule (K-6-08: `cause` not_delivered, asked for by no one).
 */
final readonly class RefundData
{
    public function __construct(
        public string $publicId,
        public string $orderPublicId,
        public int $memberId,
        public string $paymentReference,
        public int $amountMinor,
        public string $currency,
        public string $reason,
        /** requested, refunded, failed or rejected */
        public string $status,
        /** null for a not_delivered refund */
        public ?int $requestedBy,
        public ?int $approvedBy,
        public ?string $decisionReason,
        public ?string $gatewayReference,
        public ?string $gatewayMessage,
        public CarbonImmutable $createdAt,
        public ?CarbonImmutable $decidedAt,
        /** staff, or not_delivered (K-6-08) */
        public string $cause = 'staff',
    ) {}
}
