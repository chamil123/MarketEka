<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

/**
 * What other modules may know of a member's unread chat (K-4-01): the count for the navigation's
 * badge, and whether one message still waits to be read, for the notice to a member who is away.
 * Never a message's text.
 */
interface UnreadMessages
{
    /** The member's unread messages, in all their conversations. */
    public function count(int $memberId): int;

    /** The message, when it exists and its recipient has not read it yet; otherwise null. */
    public function waiting(string $messagePublicId): ?WaitingMessage;
}
