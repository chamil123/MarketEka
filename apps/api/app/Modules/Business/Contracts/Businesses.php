<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

/** Looks businesses up for other modules (the back office's verification screens, K-5-01). */
interface Businesses
{
    public function find(int $id): ?BusinessData;

    /** The business a member owns, if any. */
    public function ownedBy(int $memberId): ?BusinessData;

    /**
     * Who is in the business's team (K-5-02): its owner first, then managers and agents in the
     * order they joined.
     *
     * @return list<TeamMember>
     */
    public function team(int $businessId): array;

    /** How many invitations to the business's team wait for an answer (K-5-02). */
    public function invitationsWaiting(int $businessId): int;
}
