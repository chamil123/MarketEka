<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

/**
 * The one way to search ads (10 §3.4 condition 2): whatever the engine, callers ask here. The
 * query's text is turned into the romanised key (K-3-03), so it finds ads in any script.
 *
 * With `SearchQuery::$facets`, the result also counts the ads found by each filter's values
 * (K-3-06). Ranking and sorting (K-3-08) and the database fallback when the engine is down
 * (K-3-13) build on this.
 */
interface ListingSearch
{
    /**
     * @throws SearchUnavailable when the engine cannot answer
     */
    public function search(SearchQuery $query): SearchResult;
}
