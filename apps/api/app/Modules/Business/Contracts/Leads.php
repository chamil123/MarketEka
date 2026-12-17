<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

/**
 * What other modules may know of a business's leads (K-5-04): to whom a lead in a conversation is
 * given, so that Notifications tells that person, not the ad's seller, of a buyer's new message.
 */
interface Leads
{
    /**
     * The team member the lead on this conversation (its public id) is given to, while they and
     * the ad's seller are in the team of a verified, open business; null otherwise.
     */
    public function assigneeOf(string $conversationRef): ?int;
}
