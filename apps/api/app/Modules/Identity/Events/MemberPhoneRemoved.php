<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A number left a member's account: they removed it, or staff released it for someone who now
 * holds it. It can no longer sign in, and it must not stay on their ads (BR5: only the member's
 * verified numbers are shown). Listings takes it off their ads and drafts.
 */
final readonly class MemberPhoneRemoved implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $userId,
        /** Listings keeps an ad's numbers by this id (`contact_phone_ids`). */
        public int $phoneId,
    ) {}
}
