<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Business\Contracts\Leads;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Messaging\Contracts\UnreadMessages;
use App\Modules\Messaging\Events\MessageSent;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a member who is away that a message waits (K-4-01; 10 §12): `chat.notify_after_minutes`
 * after it came, if they still have not read it. In the notification centre, and by email when
 * they have a verified address (Inbox). Web push comes with K-4-13.
 *
 * Once per conversation: no new notice while one about it is unread. Opening the conversation
 * marks it read (MarkMessageNoticesRead), so the next unread message is told again.
 * The notice names the sender and the ad, never the message's text: a member's words are not
 * sent outside Marketeka, where a link in them could not be shown as plain text (BR11).
 *
 * In a business's conversation (K-5-04), a buyer's message is told to the team member the lead is
 * given to, or else to the ad's seller as before; a message from the business's side names the
 * business, as the buyer sees it in the chat.
 */
final class TellMemberOfUnreadMessage implements ShouldQueue
{
    public function __construct(
        private readonly UnreadMessages $unread,
        private readonly Inbox $inbox,
        private readonly Members $members,
        private readonly ListingStates $ads,
        private readonly Leads $leads,
        private readonly TrustFacts $trust,
    ) {}

    /** Seconds to wait: a member who is in the conversation reads it first. */
    public function withDelay(MessageSent $event): int
    {
        return max(0, (int) config('chat.notify_after_minutes', 5)) * 60;
    }

    public function handle(MessageSent $event): void
    {
        $waiting = $this->unread->waiting($event->messageId);
        if ($waiting === null) {
            return;
        }
        $recipientId = $waiting->recipientId;
        $name = $this->members->find($waiting->senderId)?->displayName;
        if ($waiting->businessId !== null && $waiting->toSellerSide) {
            $recipientId = $this->leads->assigneeOf($waiting->conversationId) ?? $recipientId;
        } elseif ($waiting->businessId !== null) {
            $name = $this->trust->of([$waiting->senderId])[$waiting->senderId]->verifiedBusiness ?? $name;
        }
        $told = MemberNotification::query()
            ->where('user_id', $recipientId)
            ->where('type', NoticeType::MessageReceived->value)
            ->where('data->conversation', $waiting->conversationId)
            ->whereNull('read_at')
            ->exists();
        if ($told) {
            return;
        }

        $this->inbox->notify($recipientId, NoticeType::MessageReceived, [
            'conversation' => $waiting->conversationId,
            'name' => $name,
            'title' => $this->ads->findById($waiting->listingId)?->title,
        ]);
    }
}
