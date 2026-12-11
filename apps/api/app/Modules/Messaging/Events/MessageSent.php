<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Events;

/**
 * A message was sent in a conversation (K-4-01). Live delivery (Reverb), the unread badge and
 * notices listen to it (K-4-01 part 2, K-4-02). Carries no text: listeners that need it read it.
 */
final readonly class MessageSent
{
    public function __construct(
        public string $conversationId,
        public string $messageId,
        public int $senderId,
        public int $recipientId,
    ) {}
}
