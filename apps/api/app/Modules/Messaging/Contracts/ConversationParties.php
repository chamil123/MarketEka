<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

/** The two sides of a conversation and the ad it is about (K-4-07). */
final readonly class ConversationParties
{
    public function __construct(
        public int $id,
        public string $publicId,
        public int $listingId,
        public int $buyerId,
        public int $sellerId,
    ) {}

    /** The other side, for one of its members. */
    public function otherThan(int $memberId): int
    {
        return $memberId === $this->buyerId ? $this->sellerId : $this->buyerId;
    }
}
