<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * A seller's ads as a whole (K-2-21): held off the site while their account is suspended or
 * banned, and back once it is not. Holding changes no ad's status or history; the ad is hidden
 * from buyers, its number is not shown, and search leaves it out.
 */
interface SellerAds
{
    /** Holds every ad of the seller, or releases them. Returns how many changed. */
    public function hold(int $sellerId, bool $held): int;
}
