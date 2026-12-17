<?php

declare(strict_types=1);

namespace App\Shared\Teams;

/**
 * A buyer's conversation about a business's ad (K-5-04), as TeamAccess is asked about it: the
 * conversation's public id, its business, the ad, the buyer and the ad's seller (a team member).
 */
final readonly class TeamConversation
{
    public function __construct(
        public string $ref,
        public int $businessId,
        public int $listingId,
        public int $buyerId,
        public int $sellerId,
    ) {}
}
