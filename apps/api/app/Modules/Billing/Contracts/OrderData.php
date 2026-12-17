<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** An order (K-6-02): who bought what, for how much, and how it was paid for. */
final readonly class OrderData
{
    /**
     * @param  list<OrderItemData>  $items
     * @param  list<PaymentData>  $payments  what gateways reported, the oldest first (K-6-03)
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public int $memberId,
        public ?int $businessId,
        public OrderStatus $status,
        public int $subtotalMinor,
        public int $discountMinor,
        public int $taxMinor,
        public int $totalMinor,
        public string $currency,
        public ?OrderOffer $offer,
        public ?int $grantedBy,
        public ?string $grantReason,
        public CarbonImmutable $createdAt,
        public ?CarbonImmutable $paidAt,
        public array $items,
        public array $payments = [],
        /** What the member writes on a bank transfer (K-6-13); null for any other order. */
        public ?string $payReference = null,
        /** Placed for a bank transfer and not paid yet: staff may record the transfer. */
        public bool $awaitsBankTransfer = false,
    ) {}
}
