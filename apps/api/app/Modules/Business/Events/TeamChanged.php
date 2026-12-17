<?php

declare(strict_types=1);

namespace App\Modules\Business\Events;

use App\Modules\Business\Contracts\TeamChange;
use App\Modules\Business\Contracts\TeamRole;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A business's team changed (K-5-02). Notifications tells whoever it concerns: the member invited,
 * removed or given another role; the owner when someone joins or leaves. Never carries a number.
 */
final readonly class TeamChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public TeamChange $change,
        public int $businessId,
        /** The business's name, as staff verified it. */
        public string $businessName,
        public int $ownerId,
        /** The member the change is about: the one invited, who joined, left, was removed or re-roled. */
        public int $memberId,
        /** Their role (for an invitation, the role offered). */
        public TeamRole $role,
    ) {}
}
