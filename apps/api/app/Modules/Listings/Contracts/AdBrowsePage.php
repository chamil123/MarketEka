<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

final readonly class AdBrowsePage
{
    /**
     * @param  list<string>  $publicIds  the ads of the page, in order
     * @param  int  $total  how many ads the browse finds
     * @param  array<string, array<string, int>>  $counts  field => value => ads found with it (a yes/no field's values are "true" and "false")
     */
    public function __construct(
        public array $publicIds,
        public int $total,
        public array $counts = [],
    ) {}
}
