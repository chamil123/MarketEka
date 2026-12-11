<?php

declare(strict_types=1);

namespace App\Modules\Search\Engine;

use App\Modules\Search\Contracts\SearchUnavailable;

/**
 * What Marketeka needs from a search engine (10 §3.4 condition 2): indexes of documents with an
 * `id`, settings, writes, an atomic swap of two indexes, and queries. Writes return once the
 * engine has applied them, so a change counts as indexed only when it is.
 *
 * Drivers: MeilisearchEngine (production), ArrayEngine (tests), NullEngine (search off). Another
 * engine (Typesense, OpenSearch: the review point at 5 million ads) is another driver.
 *
 * @throws SearchUnavailable from every method when the engine cannot be reached or refuses
 */
interface SearchEngine
{
    public function available(): bool;

    public function exists(string $index): bool;

    /** Creates an empty index whose documents are keyed by `id`. */
    public function create(string $index): void;

    /** Deletes an index; one that does not exist is fine. */
    public function drop(string $index): void;

    /**
     * @param  array<string, mixed>  $settings  searchable, filterable and sortable attributes, typos
     */
    public function configure(string $index, array $settings): void;

    /**
     * Adds documents, or replaces those with the same `id` whole.
     *
     * @param  list<array<string, mixed>>  $documents
     */
    public function upsert(string $index, array $documents): void;

    /**
     * @param  list<int|string>  $ids
     */
    public function delete(string $index, array $ids): void;

    /** Exchanges the contents of two indexes in one step: searches never see a half-built index. */
    public function swap(string $a, string $b): void;

    public function count(string $index): int;

    /**
     * The indexes whose names start with $prefix.
     *
     * @return list<string>
     */
    public function indexes(string $prefix): array;

    public function search(string $index, EngineQuery $query): EngineResult;

    /**
     * Several queries of one index in one request, answered in the same order (K-3-06: a facet's
     * counts are asked without that facet's own filter).
     *
     * @param  list<EngineQuery>  $queries
     * @return list<EngineResult>
     */
    public function searchMany(string $index, array $queries): array;
}
