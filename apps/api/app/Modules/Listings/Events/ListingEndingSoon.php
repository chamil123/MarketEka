<?php

declare(strict_types=1);

namespace App\Modules\Listings\Events;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * An ad will end soon (K-2-15, FR-L6): `days` is the reminder (5 or 1), `expiresAt` the moment it
 * ends. Notifications tells the seller; once it ends they can renew it free (BR3).
 */
final readonly class ListingEndingSoon implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $sellerId,
        public string $title,
        public int $days,
        public CarbonImmutable $expiresAt,
    ) {}
}
