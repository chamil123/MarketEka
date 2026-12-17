<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Business\Events\LeadUnanswered;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a business's team that a buyer has waited too long for an answer (K-5-04, 09 §5.10): the
 * person the lead is given to, or else the owner, the managers and the ad's seller, once per wait.
 * In the notification centre, and by email or on their devices as each chose for messages (Inbox);
 * never by SMS. It names the buyer and the ad and opens the conversation, never quotes the message.
 */
final class TellTeamOfWaitingLead implements ShouldQueue
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly Members $members,
        private readonly ListingStates $ads,
    ) {}

    public function handle(LeadUnanswered $event): void
    {
        $data = [
            'conversation' => $event->conversationId,
            'title' => $this->ads->findById($event->listingId)?->title,
            'name' => $this->members->find($event->buyerId)?->displayName,
            'count' => $event->minutes,
        ];
        foreach (array_unique($event->recipientIds) as $memberId) {
            $this->inbox->notify($memberId, NoticeType::LeadUnanswered, $data);
        }
    }
}
