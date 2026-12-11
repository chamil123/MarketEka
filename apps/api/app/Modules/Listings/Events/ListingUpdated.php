<?php

declare(strict_types=1);

namespace App\Modules\Listings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A seller changed an ad that stays where it is (K-2-14): a new price, "negotiable" or contact
 * choice shows at once, without a review. Search updates it (K-3-02). A change that sends the
 * ad back to review is a ListingStatusChanged instead.
 */
final readonly class ListingUpdated implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $listingId,
        public string $publicId,
        public int $sellerId,
    ) {}
}
