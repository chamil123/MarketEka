<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use Carbon\CarbonImmutable;

/**
 * Who an ad belongs to and where it is now: for other modules' records of it (appeals, K-2-19)
 * and the notices its seller gets (K-2-22). Nothing of what the ad says beyond its title.
 */
final readonly class ListingState
{
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $sellerId,
        public ListingStatus $status,
        public string $title,
        /** The published rule of its last return or removal, when it is returned or removed. */
        public ?string $ruleCode = null,
        public ?CarbonImmutable $expiresAt = null,
    ) {}
}
