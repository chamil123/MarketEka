<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/**
 * A product's price from a moment on (K-6-01): for every ad, or only for ads under one top
 * category (`categoryId`). It runs until the next price of the same product and group starts.
 */
final readonly class PriceData
{
    public function __construct(
        public int $id,
        public int $productId,
        public ?int $categoryId,
        public int $amountMinor,
        public string $currency,
        public CarbonImmutable $effectiveFrom,
        /** True while it is the price in force; false for one that starts later. */
        public bool $current,
    ) {}
}
