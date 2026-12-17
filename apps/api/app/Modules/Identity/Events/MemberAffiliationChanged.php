<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A member joined a business's team, or left it (K-5-02). Their account's kind changed with it
 * (a trader while they work for a business), and the badge their ads show. Listings marks their
 * current ads and announces the change (search re-indexes them, the website forgets their pages).
 */
final readonly class MemberAffiliationChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $memberId,
        /** The business they work for now; null: none. */
        public ?int $businessId,
        /** The business they worked for before; null: none. */
        public ?int $previousBusinessId,
    ) {}
}
