<?php

declare(strict_types=1);

namespace App\Shared\Reviews;

/**
 * Sellers' ratings, for the ad page, the seller's profile and a shop page (K-5-09, TRS-06).
 *
 * Trust keeps the reviews and implements this; Listings, Search and Business show the summary.
 * Trust depends on Listings, so Listings cannot depend on Trust: this interface is the way round
 * (as `TeamAccess` is for Messaging).
 */
interface SellerRatings
{
    public function of(int $sellerId): RatingSummary;

    /**
     * Several sellers at once, by seller id; with `together`, one summary of all their reviews
     * (a business's team, for its shop page) under the key 0.
     *
     * @param  list<int>  $sellerIds
     * @return array<int, RatingSummary>
     */
    public function ofMany(array $sellerIds, bool $together = false): array;
}
