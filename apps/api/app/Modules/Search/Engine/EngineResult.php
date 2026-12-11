<?php

declare(strict_types=1);

namespace App\Modules\Search\Engine;

final readonly class EngineResult
{
    /**
     * @param  list<array<string, mixed>>  $hits  the documents' requested fields, best first
     * @param  int  $total  how many documents match (an estimate on large results)
     * @param  array<string, array<string, int>>  $facets  facet field => value => matching documents
     *                                                     (a yes/no field's values are "true" and "false")
     * @param  array<string, array{min: int|float, max: int|float}>  $stats  facet field => the lowest and highest number among the matches
     * @param  bool  $limited  answered from the database because the engine could not (K-3-13)
     */
    public function __construct(
        public array $hits,
        public int $total,
        public int $tookMs = 0,
        public array $facets = [],
        public array $stats = [],
        public bool $limited = false,
    ) {}
}
