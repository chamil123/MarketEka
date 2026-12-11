<?php

declare(strict_types=1);

namespace App\Shared\Analytics;

use App\Shared\Health\Health;
use App\Shared\Health\HealthFigures;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What product analytics (K-4-25) adds to the health dashboard (K-4-22): how fast pages are for
 * real visitors (08 §2 O5: the 75th percentile of LCP, INP and CLS), how many who start posting
 * send an ad, how many who see results open one, and how many who see a chat warning report.
 * Shares are of browser tabs (`anon_id`), the only thread between events.
 */
final class AnalyticsHealth implements HealthFigures
{
    /** At most this many measurements for a percentile: the latest. */
    private const int SAMPLE = 50_000;

    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'vitals.lcp_p75' => $this->vital('LCP', $from, $to),
            'vitals.inp_p75' => $this->vital('INP', $from, $to),
            'vitals.cls_p75' => $this->vital('CLS', $from, $to),
            'posting.completion_share' => $this->followed(self::events('posting.step', $from, $to)->where('props->step', 'category'), self::events('posting.submitted', $from, $to)),
            'search.click_share' => $this->followed(self::events('search.results', $from, $to), self::events('search.click', $from, $to)),
            'chat.warning_report_share' => $this->followed(self::events('chat.warning_shown', $from, $to), self::events('chat.warning_report', $from, $to)),
        ];
    }

    public function now(): array
    {
        return [];
    }

    /** The 75th percentile of a Core Web Vital, across pages; null without measurements. */
    private function vital(string $metric, CarbonImmutable $from, CarbonImmutable $to): ?float
    {
        $values = self::events('web_vital', $from, $to)->where('props->metric', $metric)
            ->orderByDesc('id')->limit(self::SAMPLE)->pluck('value')
            ->filter(static fn (mixed $v): bool => $v !== null)->map(static fn (mixed $v): float => (float) $v)->values()->all();
        $p75 = Health::percentile($values, 0.75);

        return $p75 === null ? null : round($p75, $metric === 'CLS' ? 3 : 0);
    }

    /**
     * Of the tabs where the first happened, the share where the second happened too.
     *
     * @param  Builder<ActivityEvent>  $first
     * @param  Builder<ActivityEvent>  $then
     */
    private function followed(Builder $first, Builder $then): ?float
    {
        $started = $first->whereNotNull('anon_id')->distinct()->pluck('anon_id')->all();
        if ($started === []) {
            return null;
        }
        $done = 0;
        foreach (array_chunk($started, 1000) as $chunk) {
            $done += (clone $then)->whereIn('anon_id', $chunk)->distinct()->count('anon_id');
        }

        return Health::share($done, count($started));
    }

    /** @return Builder<ActivityEvent> */
    private static function events(string $name, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return ActivityEvent::query()->where('name', $name)->where('occurred_at', '>=', $from)->where('occurred_at', '<', $to);
    }
}
