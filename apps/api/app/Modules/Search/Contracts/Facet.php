<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

/**
 * How many of the ads found have each value of one thing they can be narrowed by (K-3-06, SRC-03).
 *
 * `key` is a field of the category's form ("fuel", `field` true), or one of the fixed names:
 *
 *   ad_type      value: sell, rent, wanted, ...
 *   seller_kind  value: private, trader
 *   category     value: a category id. The top categories while no category is chosen, then the
 *                categories with ads at or below the chosen one
 *   place        value: a place id, one level below the chosen place (K-3-07): the districts while
 *                no place or a province is chosen, the towns of a chosen district; none for a town
 *
 * A yes/no field counts "true" and "false". A value no ad has is absent, not 0.
 *
 * A facet where the buyer may choose several values, or one of several (ad type, seller kind, a
 * select field), is counted without its own filter: with "petrol" chosen, "diesel" still shows
 * how many ads it would add. A multi-select field ("has all of these") and a yes/no field are
 * counted with every filter.
 */
final readonly class Facet
{
    public const string AD_TYPE = 'ad_type';

    public const string SELLER_KIND = 'seller_kind';

    public const string CATEGORY = 'category';

    public const string PLACE = 'place';

    /**
     * @param  array<string, int>  $counts  value => ads found that have it
     */
    public function __construct(
        public string $key,
        public bool $field,
        public array $counts,
    ) {}

    public function count(string $value): int
    {
        return $this->counts[$value] ?? 0;
    }
}
