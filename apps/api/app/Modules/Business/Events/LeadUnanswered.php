<?php

declare(strict_types=1);

namespace App\Modules\Business\Events;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A buyer's message about a business's ad has waited without an answer for
 * `members.leads.unanswered_minutes` (K-5-04, 09 §5.10). Announced once per wait, by
 * `business:lead-alerts`. Notifications tells each of `recipientIds`: the person the lead is given
 * to, or else the owner, the managers and the ad's seller [A]. Carries ids, never a number or text.
 */
final readonly class LeadUnanswered implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<int>  $recipientIds
     */
    public function __construct(
        public string $leadId,
        public int $businessId,
        public int $listingId,
        public int $buyerId,
        /** The conversation's public id: the notice opens it. */
        public ?string $conversationId,
        public array $recipientIds,
        public CarbonImmutable $waitingSince,
        /** The wait that makes a lead late (`members.leads.unanswered_minutes`), for the notice's words. */
        public int $minutes,
    ) {}
}
