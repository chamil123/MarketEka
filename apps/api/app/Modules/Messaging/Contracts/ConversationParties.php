<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

/**
 * The two sides of a conversation and the ad it is about (K-4-07). `businessId`: the business
 * whose team answers it for the seller (K-5-04); null for a conversation between two members.
 */
final readonly class ConversationParties
{
    public function __construct(
        public int $id,
        public string $publicId,
        public int $listingId,
        public int $buyerId,
        public int $sellerId,
        public ?int $businessId = null,
    ) {}

    /**
     * The other side, for one of its members: the seller for the buyer, the buyer for anyone on
     * the seller's side (a business's team member included, K-5-04).
     */
    public function otherThan(int $memberId): int
    {
        return $memberId === $this->buyerId ? $this->sellerId : $this->buyerId;
    }
}
