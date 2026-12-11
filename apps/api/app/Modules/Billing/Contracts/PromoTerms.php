<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** The terms of a new promo code (K-6-10), as staff wrote them. Exactly one of the two discounts. */
final readonly class PromoTerms
{
    /**
     * @param  list<string>|null  $products  product codes, or null for every product
     */
    public function __construct(
        public string $code,
        public ?int $percentOff,
        public ?int $amountOffRupees,
        public ?array $products,
        public CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public ?int $maxUses,
        public int $perMember,
        public string $note,
    ) {}
}
