<?php

declare(strict_types=1);

namespace App\Shared\Limits;

/**
 * How many ads a member's business plan allows (K-6-09, 13 §4.2), for Listings to check at
 * posting. Billing implements it: Listings cannot depend on Billing, which sells boosts on its ads.
 */
interface PlanAllowance
{
    /**
     * The most ads the member may have live or waiting for review, counted as the free-ad limit
     * counts them; null for no limit (no plan limits now, BR2, or no verified business).
     */
    public function liveAds(int $memberId): ?int;
}
