<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

/**
 * A message its recipient has not read yet (UnreadMessages::waiting). Ids of members and the ad,
 * not text. `businessId`: the business whose team answers the conversation (K-5-04); null for a
 * conversation between two members. `toSellerSide`: the buyer wrote it, so the seller's side (the
 * seller, or the team) has it to read.
 */
final readonly class WaitingMessage
{
    public function __construct(
        public string $conversationId,
        public int $senderId,
        public int $recipientId,
        public int $listingId,
        public ?int $businessId = null,
        public bool $toSellerSide = false,
    ) {}
}
