<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Events;

use Carbon\CarbonImmutable;

/**
 * A message was sent in a conversation (K-4-01). Live delivery (Reverb), the unread badge and
 * notices listen to it (K-4-01 part 2, K-4-02), and a business's lead inbox (K-5-04). Carries no
 * text: listeners that need it read it.
 *
 * `recipientId` is the other side: the seller (the ad's owner) for a buyer's message, even when
 * a business's team answers it; the buyer for a message from the seller's side.
 */
final readonly class MessageSent
{
    public function __construct(
        public string $conversationId,
        public string $messageId,
        public int $senderId,
        public int $recipientId,
        /** When it was stored (UTC); null from older callers. */
        public ?CarbonImmutable $sentAt = null,
    ) {}
}
