<?php

declare(strict_types=1);

namespace App\Modules\Listings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Something about a seller that their ads show changed, without a status change: they became a
 * verified business, or lost it (K-5-01). Search re-indexes their live ads (`seller_kind`) and the
 * website's caches forget their pages and the seller's profile.
 */
final readonly class SellerAdsChanged implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<int>  $listingIds  the seller's live ads
     */
    public function __construct(
        public int $sellerId,
        public array $listingIds,
    ) {}
}
