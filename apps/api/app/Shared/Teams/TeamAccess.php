<?php

declare(strict_types=1);

namespace App\Shared\Teams;

/**
 * Who answers buyers for a business (K-5-04, BIZ-05; 08 §10): the team of a verified business
 * shares one inbox, so that two people can answer the same buyer.
 *
 * Messaging asks, for the conversations it keeps; Business, which knows the team, its roles and
 * its leads, implements it and binds it. Business listens to Messaging's events, so Messaging
 * cannot depend on Business: this interface is the way round (as `PlanAllowance` is for Billing).
 *
 * The rules (08 §10) [A]: the owner and the managers answer every lead of their business; an agent
 * answers the leads on their own ads and those assigned to them. Only while `business_accounts` is
 * on, for a business that is verified and open, about the ads of someone still in its team. A
 * member who leaves the team loses access at once: every answer is read from the team as it is now.
 */
interface TeamAccess
{
    /**
     * The business whose team answers buyers about this seller's ads: the verified, open business
     * the seller owns or works for, while business accounts are on; null otherwise. Messaging
     * records it on a conversation when it starts.
     */
    public function businessFor(int $sellerId): ?int;

    /**
     * Whether this member, who is not the conversation's seller, may read and answer it for the
     * business now.
     */
    public function mayAnswer(int $memberId, TeamConversation $conversation): bool;

    /**
     * The business conversations this member may answer besides their own; null when none (not in
     * a verified business's team, or business accounts off).
     */
    public function scopeOf(int $memberId): ?TeamScope;

    /**
     * Who may answer the conversation for the business now, its seller left out: for live updates.
     *
     * @return list<int>
     */
    public function answerers(TeamConversation $conversation): array;
}
