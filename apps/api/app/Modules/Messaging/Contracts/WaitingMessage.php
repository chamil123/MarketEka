<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

/** A message its recipient has not read yet (UnreadMessages::waiting). Ids of members and the ad, not text. */
final readonly class WaitingMessage
{
    public function __construct(
        public string $conversationId,
        public int $senderId,
        public int $recipientId,
        public int $listingId,
    ) {}
}
