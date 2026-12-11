<?php

declare(strict_types=1);

namespace App\Modules\Trust\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A different staff member decided an appeal (K-2-19). Upheld: the decision stands, with a
 * sentence for the seller; overturned: the ad went live (Listings announces that too).
 */
final readonly class AppealDecided implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $appealId,
        public int $listingId,
        public int $sellerId,
        public bool $upheld,
    ) {}
}
