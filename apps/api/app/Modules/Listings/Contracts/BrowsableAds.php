<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use InvalidArgumentException;

/**
 * The ads search may show (live, not held, not deleted), browsed straight from MySQL (K-3-13):
 * what search falls back on when its engine is down or switched off. Slower and plainer than the
 * engine: words are matched in titles as written (no romanised key, no synonyms, no typos).
 */
interface BrowsableAds
{
    /**
     * @throws InvalidArgumentException a field or operator the browse does not know
     */
    public function browse(AdBrowse $query): AdBrowsePage;
}
