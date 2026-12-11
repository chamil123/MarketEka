<?php

declare(strict_types=1);

namespace App\Modules\Search\Engine;

/**
 * A query in the engine's terms, not tied to one engine: the text already in its search key,
 * conditions that all must hold, and the order.
 *
 *   filters  [field, op, value]: op is "=" (value), "in" (list of values), ">=" or "<=" (number)
 *   sort     ["published_at:desc"]; empty is the engine's relevance
 *   facets   fields to count the matching documents by, value by value ("ad_type", "attr.fuel")
 *   words    the text as the buyer typed it, for the database fallback (K-3-13), which matches
 *            titles as written; the engine uses `text`
 */
final readonly class EngineQuery
{
    /**
     * @param  list<array{0: string, 1: string, 2: mixed}>  $filters
     * @param  list<string>  $sort
     * @param  list<string>  $fields  the document fields to return
     * @param  list<string>  $facets
     */
    public function __construct(
        public string $text,
        public array $filters = [],
        public array $sort = [],
        public int $limit = 20,
        public int $offset = 0,
        public array $fields = ['id', 'public_id'],
        public array $facets = [],
        public string $words = '',
    ) {}
}
