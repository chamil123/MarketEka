<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/** Words a buyer may type for the same thing, in any script (K-3-04). */
final readonly class SynonymGroup
{
    /**
     * @param  list<string>  $equivalents
     */
    public function __construct(
        public string $term,
        public array $equivalents,
        public SynonymScope $scope,
    ) {}

    /**
     * The term and its equivalents.
     *
     * @return list<string>
     */
    public function words(): array
    {
        return [$this->term, ...$this->equivalents];
    }
}
