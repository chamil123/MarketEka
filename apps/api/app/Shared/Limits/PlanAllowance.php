<?php

declare(strict_types=1);

namespace App\Shared\Limits;

/**
 * What a member's business plan allows (13 §4.2): how many ads, for Listings to check at posting
 * (K-6-09), and how many people in the team, for Business to check at invitation (K-5-02). Billing
 * implements it: Listings and Business cannot depend on Billing, which sells to them.
 */
interface PlanAllowance
{
    /**
     * The most ads the member may have live or waiting for review, counted as the free-ad limit
     * counts them; null for no limit (no plan limits now, BR2, or no verified business).
     */
    public function liveAds(int $memberId): ?int;

    /**
     * The most people the owner's team may have, the owner and the invitations waiting included;
     * null when the plan sets none (no plan limits now, BR2, or no verified business): the team's
     * size is then the configured one.
     */
    public function teamMembers(int $ownerId): ?int;
}
