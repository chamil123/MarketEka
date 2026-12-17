<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use Carbon\CarbonImmutable;

/**
 * One risk rule that fired on an ad (K-2-17): which rule, the published rule it hints at (staff
 * still choose the rule of their decision), its weight, and what was found.
 *
 * `detail` by rule:
 *   screening_term       field (title, description), term, match (the words as written)
 *   contact_in_text      field, match
 *   link_in_text         field, match
 *   price_outside_range  price_minor, min_minor, max_minor (null: no bound), currency
 *   burst                count, minutes
 *   earlier_removal      count, days
 *   new_seller           reason (new_account, first_ad), days (the account's age; null when unknown)
 *   photo_reused         photos (how many of the ad's photos), ads and accounts (where they were
 *                        found), removed (how many of those ads staff removed), examples (public
 *                        ids of up to three of those ads, joined by commas), days
 */
final readonly class RiskSignal
{
    /**
     * @param  array<string, string|int|null>  $detail
     */
    public function __construct(
        public RiskRule $rule,
        public ?string $ruleCode,
        public int $weight,
        public array $detail,
        public ?CarbonImmutable $at = null,
    ) {}
}
