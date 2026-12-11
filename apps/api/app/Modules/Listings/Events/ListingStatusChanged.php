<?php

declare(strict_types=1);

namespace App\Modules\Listings\Events;

use App\Modules\Listings\Contracts\ListingStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * An ad changed status (K-2-01). Search adds or drops it, Notifications tells the seller (later
 * items). Sent only once the change is saved.
 */
final readonly class ListingStatusChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $sellerId,
        public ?ListingStatus $from,
        public ListingStatus $to,
    ) {}
}
