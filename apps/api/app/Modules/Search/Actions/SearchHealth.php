<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Search\Models\SearchQueryCount;
use App\Shared\Health\Health;
use App\Shared\Health\HealthFigures;
use Carbon\CarbonImmutable;

/**
 * Search's figures for the health dashboard (K-4-22, ADM-08; 08 §14 "Does search work?"): searches
 * with words, and the share that found nothing. Searches are counted by day (UTC, QueryLog), so a
 * period counts the whole days it touches. Now: the changes waiting for the index and the lag
 * (K-3-02), which `search:status` and the alert also give.
 */
final class SearchHealth implements HealthFigures
{
    public function __construct(private readonly IndexHealth $index) {}

    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $totals = SearchQueryCount::query()
            ->where('day', '>=', $from->utc()->toDateString())
            ->where('day', '<=', $to->utc()->subSecond()->toDateString())
            ->selectRaw('COALESCE(SUM(searches), 0) AS searches, COALESCE(SUM(found), 0) AS found')
            ->first();
        $searches = (int) $totals?->getAttribute('searches');
        $found = (int) $totals?->getAttribute('found');

        return [
            'search.searches' => $searches,
            'search.zero_share' => Health::share($searches - $found, $searches),
        ];
    }

    public function now(): array
    {
        ['waiting' => $waiting, 'seconds' => $seconds] = $this->index->lag();

        return [
            'search.waiting' => $waiting,
            'search.lag_minutes' => round($seconds / 60, 1),
        ];
    }
}
