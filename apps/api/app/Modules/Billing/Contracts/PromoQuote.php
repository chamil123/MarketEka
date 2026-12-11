<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** What a promo code takes off one price (K-6-10), shown before paying. */
final readonly class PromoQuote
{
    public function __construct(
        public string $code,
        public int $subtotalMinor,
        public int $discountMinor,
        public int $totalMinor,
    ) {}
}
