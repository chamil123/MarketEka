<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * Sellers' figures over a period of days in the market's time (K-5-08, BIZ-04; 09 §5.10
 * "Analytics"): the totals, the same for the days just before (to compare), each day's views
 * and contacts, the ads with the most views, and the live ads that were seen but got no
 * contact (`quiet`).
 */
final readonly class FigureReport
{
    /**
     * @param  string  $from  the first day, Y-m-d
     * @param  string  $to  the last day (today), Y-m-d
     * @param  list<array{date: string, views: int, contacts: int}>  $days  every day of the period, the oldest first
     * @param  list<AdFigureRow>  $ads  the most viewed first
     * @param  list<AdFigureRow>  $quiet  live ads with views and no contact, the most viewed first
     * @param  int  $adsTotal  how many ads had figures or were live in the period (more than `ads` lists, at times)
     */
    public function __construct(
        public string $from,
        public string $to,
        public FigureCounts $totals,
        public FigureCounts $previous,
        public array $days,
        public array $ads,
        public array $quiet,
        public int $adsTotal,
    ) {}
}
