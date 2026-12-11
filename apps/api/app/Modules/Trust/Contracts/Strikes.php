<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use Carbon\CarbonImmutable;

/**
 * A member's strikes now (K-2-21, MODERATION.md §4): returns and removals of their ads under a
 * major or severe rule in the last 180 days, less those an appeal or a second look undid.
 */
final readonly class Strikes
{
    /**
     * @param  list<array{decision_id: int, listing_id: int, rule_code: string, at: CarbonImmutable, until: CarbonImmutable}>  $items  the newest first; `until` is when each stops counting
     */
    public function __construct(
        public array $items,
        /** As many as `ban_review` (config/moderation.php): a person with users.ban should decide. */
        public bool $banReview,
    ) {}

    public function count(): int
    {
        return count($this->items);
    }
}
