<?php

declare(strict_types=1);

namespace App\Modules\Business\Listeners;

use App\Modules\Business\Actions\LeadInbox;
use App\Modules\Business\Contracts\LeadSource;
use App\Modules\Messaging\Contracts\Conversations;
use App\Modules\Messaging\Events\ContactRevealed;
use App\Modules\Messaging\Events\MessageSent;
use Throwable;

/**
 * Keeps the lead inbox (K-5-04) from Messaging's events: a message in a business's conversation,
 * and a signed-in buyer's look at the number or WhatsApp of a business's ad. A guest's reveal has
 * no one to answer and makes no lead.
 *
 * Not queued, so the inbox shows a lead as soon as the buyer is in touch; and it never fails what
 * the buyer did: a lead that cannot be written is reported and dropped, as an ad's figures are.
 */
final readonly class RecordLeads
{
    public function __construct(
        private LeadInbox $leads,
        private Conversations $conversations,
    ) {}

    public function handle(MessageSent|ContactRevealed $event): void
    {
        try {
            if ($event instanceof MessageSent) {
                $conversation = $this->conversations->findByPublicId($event->conversationId);
                if ($conversation !== null && $conversation->businessId !== null) {
                    $this->leads->recordMessage($conversation, $event->senderId, $event->sentAt ?? now()->toImmutable());
                }

                return;
            }
            if ($event->viewerUserId !== null) {
                $this->leads->recordReveal($event->listingId, $event->sellerId, $event->viewerUserId, LeadSource::from($event->kind), now()->toImmutable());
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
