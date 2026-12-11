<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** One grant of free credits (K-6-10): a number of one boost, until a date. */
final readonly class CreditData
{
    /**
     * @param  'launch'|'staff'  $source
     */
    public function __construct(
        public string $publicId,
        public string $productCode,
        public string $productName,
        public int $units,
        public int $used,
        public int $left,
        public string $source,
        public CarbonImmutable $expiresAt,
        public CarbonImmutable $createdAt,
        public ?int $grantedBy,
        public ?string $reason,
    ) {}
}
