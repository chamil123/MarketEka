<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

use App\Shared\I18n\Script;

final readonly class SearchResult
{
    /**
     * @param  list<string>  $publicIds  the ads found, best first
     * @param  int  $total  how many match (an estimate when there are many)
     * @param  Script  $script  the script the query is written in
     * @param  list<Facet>  $facets  counts by filter value, when the query asked for them
     * @param  bool  $limited  found in the database because the search engine could not answer (K-3-13):
     *                         words matched in titles as written, some filters not counted
     */
    public function __construct(
        public array $publicIds,
        public int $total,
        public int $page,
        public int $perPage,
        public Script $script,
        public int $tookMs = 0,
        public array $facets = [],
        public bool $limited = false,
        /** How many of the ads found have the "Urgent" label running, when the query asked for counts (K-6-06). */
        public ?int $urgent = null,
    ) {}

    /** The counts of a form field ("fuel"), or of a fixed facet (Facet::AD_TYPE). */
    public function facet(string $key, bool $field = true): ?Facet
    {
        foreach ($this->facets as $facet) {
            if ($facet->key === $key && $facet->field === $field) {
                return $facet;
            }
        }

        return null;
    }
}
