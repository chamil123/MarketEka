<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * The search synonym dictionary of the default market, as Search reads it (K-3-04): its active
 * groups, cached with the catalogue. Changes send Catalogue\Events\SynonymsChanged.
 */
interface SearchSynonyms
{
    /** @return list<SynonymGroup> */
    public function active(): array;
}
