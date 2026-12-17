<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Contracts\TeamRole;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessLead;

/**
 * A member's place in the team of a verified, open business (K-5-04; 08 §10), and what it lets
 * them do with its leads [A]:
 *
 * - the owner and the managers see, answer and change every lead of the business, and give leads
 *   to anyone in the team;
 * - an agent sees and answers the leads on their own ads and those given to them; they change a
 *   lead given to them, or one on their own ad that is given to no one.
 *
 * And with the team's ads (K-5-05): the owner and the managers manage everyone's, an agent their own.
 */
final readonly class TeamSeat
{
    /**
     * @param  list<int>  $team  everyone in the team now, the owner included
     */
    public function __construct(
        public int $memberId,
        public Business $business,
        public TeamRole $role,
        public array $team,
    ) {}

    /** The owner or a manager: every lead is theirs to see, answer and give. */
    public function seesAll(): bool
    {
        return $this->role !== TeamRole::Agent;
    }

    /** The member may see and answer the lead. */
    public function mayAnswer(BusinessLead $lead): bool
    {
        return $lead->business_id === $this->business->id && in_array($lead->seller_id, $this->team, true)
            && ($this->seesAll() || $lead->seller_id === $this->memberId || $lead->assigned_member_id === $this->memberId);
    }

    /** The member may change the lead's status. */
    public function mayChangeStatus(BusinessLead $lead): bool
    {
        return $this->mayAnswer($lead) && ($this->seesAll() || $lead->assigned_member_id === $this->memberId
            || ($lead->assigned_member_id === null && $lead->seller_id === $this->memberId));
    }

    /** The member may give leads to someone in the team, or take them back. */
    public function mayAssign(): bool
    {
        return $this->seesAll();
    }

    /**
     * Whose ads the member manages with the team's tools (K-5-05; 08 §10): everyone's in the team
     * for the owner ("all business ads") and the managers ("manage ads"), their own for an agent
     * ("manage own ads").
     *
     * @return list<int>
     */
    public function adSellers(): array
    {
        return $this->seesAll() ? $this->team : [$this->memberId];
    }
}
