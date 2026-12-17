<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\LocalTimes;
use App\Shared\Health\Health;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The marketplace's health (K-4-22, ADM-08; 08 §2 O2, O4, §14; FR-D5): new ads, review time and
 * the queues, appeals, reports, sign-ups and sign-in codes, contacts, and searches that found
 * nothing. Each figure over the last 24 hours, 7 days or 30 days, beside the period before it, and
 * against the target 08 §2 sets where there is one. The modules give the figures (`Health`); this
 * screen only arranges and names them.
 */
final class HealthController
{
    /** The periods, in hours. */
    private const array PERIODS = ['24h' => 24, '7d' => 168, '30d' => 720];

    /** Figures are computed at most every 5 minutes: they read whole tables. */
    private const int CACHE_SECONDS = 300;

    /**
     * The sections and their figures, in order. `kind`: count, minutes, share (0 to 1), ms or number. `now`: how
     * things stand, not over the period. `better`: which way is good, for the comparison. `target`:
     * 08 §2's, as a lowest (`min`) or highest (`max`) value.
     *
     * @var array<string, list<array{key: string, kind: string, now?: bool, better?: string, target?: array{min?: float, max?: float}}>>
     */
    private const array SECTIONS = [
        'ads' => [
            ['key' => 'ads.submitted', 'kind' => 'count', 'better' => 'up'],
            ['key' => 'ads.published', 'kind' => 'count', 'better' => 'up'],
            ['key' => 'ads.live', 'kind' => 'count', 'now' => true],
            ['key' => 'ads.responded_share', 'kind' => 'share', 'better' => 'up', 'target' => ['min' => 0.4]],
        ],
        'review' => [
            ['key' => 'queue.waiting', 'kind' => 'count', 'now' => true],
            ['key' => 'queue.high_risk', 'kind' => 'count', 'now' => true],
            ['key' => 'queue.new_seller', 'kind' => 'count', 'now' => true],
            ['key' => 'queue.standard', 'kind' => 'count', 'now' => true],
            ['key' => 'queue.oldest_minutes', 'kind' => 'minutes', 'now' => true, 'target' => ['max' => 30]],
            ['key' => 'review.decisions', 'kind' => 'count'],
            ['key' => 'review.median_minutes', 'kind' => 'minutes', 'better' => 'down', 'target' => ['max' => 30]],
            ['key' => 'review.p90_minutes', 'kind' => 'minutes', 'better' => 'down'],
            ['key' => 'review.returned', 'kind' => 'count'],
            ['key' => 'review.removed', 'kind' => 'count'],
            ['key' => 'review.with_rule_share', 'kind' => 'share', 'target' => ['min' => 1.0]],
            ['key' => 'review.held', 'kind' => 'count'],
            ['key' => 'review.held_fine_share', 'kind' => 'share'],
            ['key' => 'checks.waiting', 'kind' => 'count', 'now' => true],
        ],
        'appeals' => [
            ['key' => 'appeals.opened', 'kind' => 'count'],
            ['key' => 'appeals.decided', 'kind' => 'count'],
            ['key' => 'appeals.overturned_share', 'kind' => 'share', 'better' => 'down', 'target' => ['max' => 0.15]],
            ['key' => 'appeals.waiting', 'kind' => 'count', 'now' => true],
        ],
        'reports' => [
            ['key' => 'reports.new', 'kind' => 'count'],
            ['key' => 'reports.handled', 'kind' => 'count'],
            ['key' => 'reports.actioned_share', 'kind' => 'share'],
            ['key' => 'reports.waiting', 'kind' => 'count', 'now' => true],
        ],
        'members' => [
            ['key' => 'members.joined', 'kind' => 'count', 'better' => 'up'],
            ['key' => 'codes.sent', 'kind' => 'count'],
            ['key' => 'codes.used_share', 'kind' => 'share', 'better' => 'up'],
            ['key' => 'codes.not_sent', 'kind' => 'count', 'better' => 'down', 'target' => ['max' => 0]],
            ['key' => 'codes.whatsapp_share', 'kind' => 'share'],
        ],
        'contacts' => [
            ['key' => 'contacts.conversations', 'kind' => 'count', 'better' => 'up'],
            ['key' => 'contacts.answered_share', 'kind' => 'share', 'better' => 'up'],
            ['key' => 'contacts.numbers_shown', 'kind' => 'count', 'better' => 'up'],
            ['key' => 'contacts.whatsapp_opened', 'kind' => 'count', 'better' => 'up'],
            // Buyers a verified business has left without an answer past members.leads.unanswered_minutes (K-5-04).
            ['key' => 'contacts.business_leads_waiting', 'kind' => 'count', 'now' => true],
        ],
        'search' => [
            ['key' => 'search.searches', 'kind' => 'count', 'better' => 'up'],
            ['key' => 'search.zero_share', 'kind' => 'share', 'better' => 'down'],
            ['key' => 'search.click_share', 'kind' => 'share', 'better' => 'up'],
            // The index behind the ads (K-3-02): the alert goes out past search.lag.alert_seconds (5 minutes).
            ['key' => 'search.waiting', 'kind' => 'count', 'now' => true],
            ['key' => 'search.lag_minutes', 'kind' => 'minutes', 'now' => true, 'target' => ['max' => 5]],
        ],
        // Backups (K-1-06, K-L-03): one a night; a restore drill every quarter (10).
        'operations' => [
            ['key' => 'backup.age_hours', 'kind' => 'number', 'now' => true, 'target' => ['max' => 26]],
            ['key' => 'backup.drill_days', 'kind' => 'count', 'now' => true, 'target' => ['max' => 92]],
        ],
        // From product analytics (K-4-25): what real visitors meet. 08 §2 O5 for the vitals.
        'experience' => [
            ['key' => 'vitals.lcp_p75', 'kind' => 'ms', 'better' => 'down', 'target' => ['max' => 2500]],
            ['key' => 'vitals.inp_p75', 'kind' => 'ms', 'better' => 'down', 'target' => ['max' => 200]],
            ['key' => 'vitals.cls_p75', 'kind' => 'number', 'better' => 'down', 'target' => ['max' => 0.1]],
            ['key' => 'posting.completion_share', 'kind' => 'share', 'better' => 'up'],
            ['key' => 'chat.warning_report_share', 'kind' => 'share'],
        ],
    ];

    public function __construct(
        private readonly Health $health,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $period = (string) $request->query('period', '7d');
        if (! array_key_exists($period, self::PERIODS)) {
            $period = '7d';
        }

        $data = Cache::remember("backoffice.health.{$period}", self::CACHE_SECONDS, fn (): array => $this->measure(self::PERIODS[$period]));

        return Inertia::render('health/Index', [
            'period' => $period,
            'periods' => array_map(static fn (string $key): array => ['key' => $key, 'url' => route('backoffice.health', ['period' => $key], false)], array_keys(self::PERIODS)),
            'sections' => self::sections($data['now'], $data['current'], $data['previous']),
            'from' => $this->times->dateTime(CarbonImmutable::parse($data['from'])),
            'to' => $this->times->dateTime(CarbonImmutable::parse($data['to'])),
        ]);
    }

    /**
     * @return array{from: string, to: string, now: array<string, int|float|null>, current: array<string, int|float|null>, previous: array<string, int|float|null>}
     */
    private function measure(int $hours): array
    {
        $to = CarbonImmutable::now('UTC');
        $from = $to->subHours($hours);

        return [
            'from' => $from->toIso8601ZuluString(),
            'to' => $to->toIso8601ZuluString(),
            'now' => $this->health->now(),
            'current' => $this->health->over($from, $to),
            'previous' => $this->health->over($from->subHours($hours), $from),
        ];
    }

    /**
     * @param  array<string, int|float|null>  $now
     * @param  array<string, int|float|null>  $current
     * @param  array<string, int|float|null>  $previous
     * @return list<array{key: string, title: string, figures: list<array<string, mixed>>}>
     */
    private static function sections(array $now, array $current, array $previous): array
    {
        $sections = [];
        foreach (self::SECTIONS as $section => $figures) {
            $sections[] = [
                'key' => $section,
                'title' => __("backoffice::health.sections.{$section}"),
                'figures' => array_map(static function (array $figure) use ($now, $current, $previous): array {
                    $label = str_replace('.', '_', $figure['key']);
                    $isNow = $figure['now'] ?? false;
                    $value = $isNow ? ($now[$figure['key']] ?? null) : ($current[$figure['key']] ?? null);
                    $target = $figure['target'] ?? null;

                    return [
                        'key' => $figure['key'],
                        'label' => __("backoffice::health.figures.{$label}"),
                        'help' => Lang::has("backoffice::health.help.{$label}") ? __("backoffice::health.help.{$label}") : null,
                        'kind' => $figure['kind'],
                        'now' => $isNow,
                        'value' => $value,
                        'previous' => $isNow ? null : ($previous[$figure['key']] ?? null),
                        'better' => $figure['better'] ?? null,
                        'target' => $target,
                        'met' => self::met($value, $target),
                    ];
                }, $figures),
            ];
        }

        return $sections;
    }

    /** @param array{min?: float, max?: float}|null $target */
    private static function met(int|float|null $value, ?array $target): ?bool
    {
        if ($value === null || $target === null) {
            return null;
        }

        return (! isset($target['min']) || $value >= $target['min']) && (! isset($target['max']) || $value <= $target['max']);
    }
}
