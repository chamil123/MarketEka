<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use Carbon\CarbonImmutable;

/**
 * The paid placements of ads (K-6-01, K-6-06). Billing decides what was bought and when it runs;
 * this keeps the result on the ad, so search, the cards and the ad page read it with the ad. Each
 * change re-indexes the ad and forgets its cached page (ListingUpdated). A placement ends by
 * itself at its time: nothing has to run when it does.
 */
interface AdPlacements
{
    /** An ad by its public id, or null. */
    public function find(string $publicId): ?PromotableAd;

    public function findById(int $listingId): ?PromotableAd;

    /** Puts the ad back at the top of the "newest" order, now. */
    public function bump(int $listingId): void;

    /**
     * Gives the ad a placement that lasts until `until`. A placement it has for longer is kept:
     * this only ever extends.
     */
    public function place(int $listingId, AdPlacement $placement, CarbonImmutable $until): void;

    /** Ends a placement now (a cancelled or refunded boost). */
    public function withdraw(int $listingId, AdPlacement $placement): void;
}
