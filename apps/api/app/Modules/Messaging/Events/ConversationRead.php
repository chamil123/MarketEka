<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Events;

/**
 * A member read a conversation: every message the other side sent in it is now read (K-4-01).
 * Notifications marks its notices about the conversation read, so the bell agrees with the chat.
 */
final readonly class ConversationRead
{
    public function __construct(
        public string $conversationId,
        public int $memberId,
    ) {}
}
