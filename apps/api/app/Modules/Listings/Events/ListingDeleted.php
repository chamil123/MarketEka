<?php

declare(strict_types=1);

namespace App\Modules\Listings\Events;

use App\Modules\Listings\Contracts\ListingStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A seller deleted an ad (K-2-14): it left the site and their list at once. Search drops it
 * (K-3). The row is kept, hidden, for the retention period (11 §5).
 */
final readonly class ListingDeleted implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $sellerId,
        public ListingStatus $status,
    ) {}
}
