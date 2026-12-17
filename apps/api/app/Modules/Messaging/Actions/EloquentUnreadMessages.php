<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\Contracts\UnreadMessages;
use App\Modules\Messaging\Contracts\WaitingMessage;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;

/**
 * UnreadMessages from the conversations' own counts and the messages' read times (K-4-01). On the
 * seller's side of a business's conversations, the team shares one count (K-5-04): each member
 * who may answer one counts its unread messages.
 */
final readonly class EloquentUnreadMessages implements UnreadMessages
{
    public function __construct(private ConversationAccess $access) {}

    public function count(int $memberId): int
    {
        $scope = $this->access->scopeOf($memberId);

        return (int) Conversation::query()->where('buyer_id', $memberId)->sum('buyer_unread')
            + (int) ConversationAccess::sellerSide(Conversation::query(), $memberId, $scope)->sum('seller_unread');
    }

    public function waiting(string $messagePublicId): ?WaitingMessage
    {
        $message = Message::query()->where('public_id', $messagePublicId)->whereNull('read_at')->first();
        $conversation = $message === null ? null : Conversation::query()->find($message->conversation_id);
        if ($message === null || $conversation === null) {
            return null;
        }

        return new WaitingMessage(
            $conversation->public_id,
            $message->sender_id,
            $conversation->otherThan($message->sender_id),
            $conversation->listing_id,
            $conversation->business_id,
            $conversation->isBuyer($message->sender_id),
        );
    }
}
