<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Events;

/**
 * A member read a conversation: every message the other side sent in it is now read (K-4-01).
 * Notifications marks its notices about the conversation read, so the bell agrees with the chat.
 * On the seller's side of a business's conversation (K-5-04) the team shares the count, so every
 * team member's notices about it are read: `buyerId` tells the sides apart.
 */
final readonly class ConversationRead
{
    public function __construct(
        public string $conversationId,
        public int $memberId,
        /** The conversation's buyer; null from older callers (then only the member's own notices). */
        public ?int $buyerId = null,
    ) {}

    /** The one who read it is on the seller's side. */
    public function bySellerSide(): bool
    {
        return $this->buyerId !== null && $this->memberId !== $this->buyerId;
    }
}
