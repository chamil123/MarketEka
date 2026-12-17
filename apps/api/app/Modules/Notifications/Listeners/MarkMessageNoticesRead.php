<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Messaging\Events\ConversationRead;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;

/**
 * A member read a conversation: its notices in the notification centre are read too, so the bell
 * agrees with the chat (K-4-01). Not queued: one small update, and the bell is asked again at once.
 * On the seller's side of a business's conversation the team shares the count (K-5-04): one who
 * reads it reads the notices about it of everyone on that side, and its "waiting" notices too.
 */
final class MarkMessageNoticesRead
{
    public function handle(ConversationRead $event): void
    {
        MemberNotification::query()
            ->when(
                $event->bySellerSide(),
                static fn ($query) => $query->where('user_id', '!=', $event->buyerId)->whereIn('type', [NoticeType::MessageReceived->value, NoticeType::LeadUnanswered->value]),
                static fn ($query) => $query->where('user_id', $event->memberId)->where('type', NoticeType::MessageReceived->value),
            )
            ->where('data->conversation', $event->conversationId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
