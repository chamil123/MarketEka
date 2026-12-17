<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Trust\Contracts\TransparencyFigures;
use App\Shared\Health\Health;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The figures for the transparency note (K-5-19, TRS-13; 14: "a yearly transparency note (ads
 * reviewed, removed, appeals upheld)"): what moderation did in a calendar year of market time, as
 * counts. Ads sent in and published, staff decisions by outcome and by rule, appeals, reports,
 * account measures, requests from authorities and reviews hidden. Counts only: no member, ad or
 * staff member is named, so the page can be copied into a public note as it is. The modules give
 * the figures (Trust's `TransparencyFigures`, and `Health` for the ads); this screen only arranges
 * and names them. A person writes the note itself.
 */
final readonly class TransparencyController
{
    /** The years offered: this one and those before it. */
    private const int YEARS = 5;

    /** Figures are counted at most this often: they read a year of several tables. */
    private const int CACHE_SECONDS = 900;

    public function __construct(
        private TransparencyFigures $figures,
        private Health $health,
        private RuleCodes $rules,
        private Markets $markets,
        private LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $zone = $this->markets->default()->timezone;
        $now = CarbonImmutable::now($zone);
        $year = (int) $request->query('year', (string) $now->year);
        if ($year > $now->year || $year <= $now->year - self::YEARS) {
            $year = $now->year;
        }
        $from = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $zone) ?? $now->startOfYear();
        $end = $from->addYear();
        $to = $end->greaterThan($now) ? $now : $end;

        /** @var array{trust: array<string, mixed>, ads: array{submitted: int, published: int}} $data */
        $data = Cache::remember("backoffice.transparency.{$year}", self::CACHE_SECONDS, function () use ($from, $to): array {
            $health = $this->health->over($from->utc(), $to->utc());

            return [
                'trust' => $this->figures->over($from->utc(), $to->utc()),
                'ads' => ['submitted' => (int) ($health['ads.submitted'] ?? 0), 'published' => (int) ($health['ads.published'] ?? 0)],
            ];
        });
        $trust = $data['trust'];
        $locale = Locale::current();
        $decided = $trust['appeals']['upheld'] + $trust['appeals']['overturned'];

        return Inertia::render('transparency/Index', [
            'year' => $year,
            'years' => array_map(static fn (int $y): array => ['year' => $y, 'url' => route('backoffice.transparency', ['year' => $y], false)], range($now->year, $now->year - self::YEARS + 1)),
            'from' => $this->times->dateTime($from),
            'to' => $this->times->dateTime($to),
            // The year is not over: the figures still grow.
            'partial' => $end->greaterThan($now),
            'sections' => [
                self::section('ads', ['submitted' => $data['ads']['submitted'], 'published' => $data['ads']['published']]),
                self::section('decisions', [
                    'reviewed' => $trust['decisions']['approved'] + $trust['decisions']['returned'] + $trust['decisions']['removed'],
                    'approved' => $trust['decisions']['approved'],
                    'returned' => $trust['decisions']['returned'],
                    'removed' => $trust['decisions']['removed'],
                    'by_rules' => $trust['decisions']['by_rules'],
                ]),
                self::section('appeals', [
                    'opened' => $trust['appeals']['opened'],
                    'decided' => $decided,
                    'upheld' => $trust['appeals']['upheld'],
                    'overturned' => $trust['appeals']['overturned'],
                ], ['overturned_share' => Health::share($trust['appeals']['overturned'], $decided)]),
                self::section('reports', $trust['reports']),
                self::section('accounts', $trust['accounts']),
                self::section('legal', [...$trust['legal'], 'total' => array_sum($trust['legal'])]),
                self::section('reviews', $trust['reviews']),
            ],
            // Returns and removals by rule, with the rule's public title (the rules page uses the same).
            'rules' => array_map(fn (array $rule): array => [
                'code' => $rule['code'],
                'title' => $this->rules->find($rule['code'])?->title($locale) ?? $rule['code'],
                'returned' => $rule['returned'],
                'removed' => $rule['removed'],
            ], $trust['rules']),
        ]);
    }

    /**
     * @param  array<string, int>  $counts
     * @param  array<string, float|null>  $shares  a share from 0 to 1, or null when there is nothing to divide
     * @return array{key: string, title: string, rows: list<array{key: string, label: string, value: int|float|null, kind: 'count'|'share'}>}
     */
    private static function section(string $key, array $counts, array $shares = []): array
    {
        $rows = [];
        foreach ($counts as $row => $value) {
            $rows[] = ['key' => $row, 'label' => (string) __("backoffice::transparency.rows.{$key}.{$row}"), 'value' => $value, 'kind' => 'count'];
        }
        foreach ($shares as $row => $value) {
            $rows[] = ['key' => $row, 'label' => (string) __("backoffice::transparency.rows.{$key}.{$row}"), 'value' => $value, 'kind' => 'share'];
        }

        return ['key' => $key, 'title' => (string) __("backoffice::transparency.sections.{$key}"), 'rows' => $rows];
    }
}
