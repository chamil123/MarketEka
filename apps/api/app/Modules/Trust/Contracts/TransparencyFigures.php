<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use Carbon\CarbonImmutable;

/**
 * What moderation did over a period, as counts, for the transparency note (K-5-19, TRS-13; 14:
 * "ads reviewed, removed, appeals upheld"). Counts only: never a member, an ad or a staff member.
 * The back office shows them (Transparency screen); a person writes the public note from them.
 */
interface TransparencyFigures
{
    /**
     * From `$from` up to `$to` (UTC).
     *
     * - `decisions`: staff decisions on ads, by outcome; `by_rules`: ads the risk rules let through
     *   without a person.
     * - `rules`: returns and removals by rule code, the most used first.
     * - `appeals`: opened in the period; of those decided in it, how many kept the decision
     *   (`upheld`) and how many changed it (`overturned`).
     * - `reports`: received in the period; of those handled in it, acted on or dismissed.
     * - `accounts`: sanctions that started in the period, by kind, with those lifted in it.
     * - `legal`: requests from authorities received in the period, by kind.
     * - `reviews`: members' reviews of sellers hidden by staff in the period.
     *
     * @return array{
     *     decisions: array{approved: int, returned: int, removed: int, by_rules: int},
     *     rules: list<array{code: string, returned: int, removed: int}>,
     *     appeals: array{opened: int, upheld: int, overturned: int},
     *     reports: array{received: int, actioned: int, dismissed: int},
     *     accounts: array{warning: int, posting_block: int, suspension: int, ban: int, lifted: int},
     *     legal: array{disclosure: int, takedown: int, preservation: int},
     *     reviews: array{hidden: int},
     * }
     */
    public function over(CarbonImmutable $from, CarbonImmutable $to): array;
}
