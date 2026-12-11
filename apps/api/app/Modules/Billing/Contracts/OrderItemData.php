<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** One line of an order: a product, for an ad when it is a boost, and when it runs. */
final readonly class OrderItemData
{
    public function __construct(
        public string $productCode,
        public string $productName,
        public ?int $listingId,
        public int $unitPriceMinor,
        public int $quantity,
        public ?CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
    ) {}
}
