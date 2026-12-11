<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * A browse of the live ads in MySQL, for search when its engine cannot answer (K-3-13, 10 §7
 * "Fallback"). Conditions and orders use the search index's field names, so Search can send its
 * own query unchanged:
 *
 *   conditions  [field, op, value], all must hold. Fields: category_id, province_id, district_id,
 *               city_id, ad_type, seller_kind, price_minor, negotiable, published_at (Unix
 *               seconds), and attr.<field> for the category's fields. Ops: "=" and "in" (for a
 *               multi-select field: has it), ">=" and "<=" (numbers; a measure in its first unit).
 *   words       matched in titles only, every word (a full-text match on MySQL)
 *   sort        ["price_minor:asc", "published_at:desc"]; empty is the newest first. Ads without a
 *               price come last in a price order.
 *   countBy     fields to count the ads found by, value by value; a multi-select field is not
 *               counted
 */
final readonly class AdBrowse
{
    /**
     * @param  list<array{0: string, 1: string, 2: mixed}>  $conditions
     * @param  list<string>  $sort
     * @param  list<string>  $countBy
     */
    public function __construct(
        public int $marketId,
        public string $words = '',
        public array $conditions = [],
        public array $sort = [],
        public int $limit = 20,
        public int $offset = 0,
        public array $countBy = [],
    ) {}
}
