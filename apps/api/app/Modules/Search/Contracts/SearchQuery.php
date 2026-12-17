<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\FieldFilter;

/**
 * A search of the default market's ads: words as the buyer typed them, in any script, and the
 * filters. A category includes the ones below it; a place is a province, district or town.
 *
 * `filters` are conditions on the fields of the chosen category's form, read from a results
 * page's address by Catalogue's `AttributeRules::filters()`; without a category they are ignored.
 * Prices are whole units of the market's currency (rupees).
 */
final readonly class SearchQuery
{
    /**
     * @param  list<FieldFilter>  $filters
     * @param  string|null  $sellerKind  private or trader
     * @param  bool  $facets  also count the ads found by each filter's values (SearchResult::$facets)
     * @param  SearchSort  $sort  the order of the ads found (K-3-08)
     */
    public function __construct(
        public string $text = '',
        public ?int $categoryId = null,
        public ?int $placeId = null,
        public ?AdType $adType = null,
        public int $page = 1,
        public int $perPage = 20,
        public array $filters = [],
        public ?int $priceMin = null,
        public ?int $priceMax = null,
        public ?string $sellerKind = null,
        public bool $facets = false,
        public SearchSort $sort = SearchSort::Relevance,
        /** Only ads on the site since then (Unix seconds): a saved search's new ads (K-4-12). */
        public ?int $publishedFrom = null,
        /** Only ads with a paid "Urgent" label running (K-6-06, `urgent=1`). */
        public bool $urgent = false,
        /** Only ads holding this paid placement now: `top` or `featured`, for their labelled slots (K-6-06). */
        public ?string $placement = null,
        /** With a town as the place: also the ads of the towns within this many kilometres of it (K-5-14). Ignored for a district or a province. */
        public ?int $radiusKm = null,
    ) {}
}
