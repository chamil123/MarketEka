<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * Counts what happens to an ad for its seller's figures (K-4-16, BIZ-04): each count lands on the
 * ad's row for the day, in the market's time. Counts are buffered and written in batches
 * (K-4-17), so they may reach the figures up to a minute later, and a popular ad never makes its
 * row a point of contention. Counting never fails the action it counts.
 */
interface AdStats
{
    /** One more (or `by` more; a removed save is -1). */
    public function count(int $listingId, AdStat $stat, int $by = 1): void;
}
