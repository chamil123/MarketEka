<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\Contracts\UnreadMessages;
use App\Modules\Messaging\Contracts\WaitingMessage;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;

/** UnreadMessages from the conversations' own counts and the messages' read times (K-4-01). */
final class EloquentUnreadMessages implements UnreadMessages
{
    public function count(int $memberId): int
    {
        // A member is the buyer or the seller of a conversation, never both (no chat about one's own ad).
        return (int) Conversation::query()->where('buyer_id', $memberId)->sum('buyer_unread')
            + (int) Conversation::query()->where('seller_id', $memberId)->sum('seller_unread');
    }

    public function waiting(string $messagePublicId): ?WaitingMessage
    {
        $message = Message::query()->where('public_id', $messagePublicId)->whereNull('read_at')->first();
        $conversation = $message === null ? null : Conversation::query()->find($message->conversation_id);
        if ($message === null || $conversation === null) {
            return null;
        }

        return new WaitingMessage($conversation->public_id, $message->sender_id, $conversation->otherThan($message->sender_id), $conversation->listing_id);
    }
}
