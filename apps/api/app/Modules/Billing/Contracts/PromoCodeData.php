<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** A promo code as staff see it (K-6-10), with how often it was used. */
final readonly class PromoCodeData
{
    /**
     * @param  list<string>|null  $products  product codes, or null for every product
     * @param  'upcoming'|'open'|'ended'|'stopped'  $state
     */
    public function __construct(
        public int $id,
        public string $code,
        public ?int $percentOff,
        public ?int $amountOffMinor,
        public string $currency,
        public ?array $products,
        public CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public ?int $maxUses,
        public int $perMember,
        public int $uses,
        public string $note,
        public int $createdBy,
        public ?CarbonImmutable $stoppedAt,
        public string $state,
    ) {}
}
