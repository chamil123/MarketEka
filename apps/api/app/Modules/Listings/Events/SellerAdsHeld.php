<?php

declare(strict_types=1);

namespace App\Modules\Listings\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A seller's ads were held off the site while their account is suspended or banned, or released
 * (K-2-21). No status changed; search drops or restores them (K-3-02).
 */
final readonly class SellerAdsHeld implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<int>  $listingIds  the ads whose hold changed
     */
    public function __construct(
        public int $sellerId,
        public bool $held,
        public array $listingIds,
    ) {}
}
