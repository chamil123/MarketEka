<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;

/**
 * Reading ads' figures over a period (K-5-08, BIZ-04), for the business dashboard's analytics and
 * the results of a boost (09 §5.10). The figures are those counted by `AdStats`; days are the
 * market's days. Counting stays with `AdStats`: this only reads.
 */
interface AdFigures
{
    /**
     * These sellers' figures over the last `days` days, today included, with the days before to
     * compare, and their ads by views (names in the given language).
     *
     * @param  list<int>  $sellerIds
     */
    public function report(array $sellerIds, int $days, Locale $locale): FigureReport;

    /** One ad's figures from one day to another, both included (Y-m-d dates in the market's time). */
    public function between(int $listingId, CarbonImmutable $from, CarbonImmutable $to): FigureCounts;
}
