<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Trust\Contracts\AppealStatus;
use App\Modules\Trust\Contracts\CheckStatus;
use App\Modules\Trust\Contracts\Outcome;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\DecisionCheck;
use App\Modules\Trust\Models\ModerationDecision;
use App\Modules\Trust\Models\Report;
use App\Shared\Health\Health;
use App\Shared\Health\HealthFigures;
use Carbon\CarbonImmutable;

/**
 * Moderation's figures for the health dashboard (K-4-22, ADM-08; 08 §2 O4): how long review takes,
 * whether every return and removal names a rule, how appeals end, and the reports.
 */
final class TrustHealth implements HealthFigures
{
    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        // Staff decisions only: an approval by the rules waits for nobody.
        $decisions = ModerationDecision::query()->whereNotNull('staff_id')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->get(['decision', 'rule_code', 'seconds_in_queue', 'risk_signals']);
        $minutes = $decisions->pluck('seconds_in_queue')->filter(static fn (mixed $s): bool => $s !== null)
            ->map(static fn (mixed $s): float => (int) $s / 60)->values()->all();
        $against = $decisions->filter(static fn (ModerationDecision $d): bool => $d->decision !== Outcome::Approve);
        // Ads the risk rules held for a person (the signals the decision was made with), and of
        // those the ones a person found fine: MODERATION.md §7, to prune the screening terms.
        $held = $decisions->filter(static fn (ModerationDecision $d): bool => $d->risk_signals !== []);

        $appeals = Appeal::query()->whereNotNull('decided_at')->where('decided_at', '>=', $from)->where('decided_at', '<', $to)
            ->whereIn('status', [AppealStatus::Upheld->value, AppealStatus::Overturned->value])->pluck('status')
            ->map(static fn (mixed $status): string => $status instanceof AppealStatus ? $status->value : (string) $status);

        $handled = Report::query()->whereNotNull('handled_at')->where('handled_at', '>=', $from)->where('handled_at', '<', $to)->pluck('status');

        return [
            'review.decisions' => $decisions->count(),
            'review.median_minutes' => self::rounded(Health::median($minutes)),
            'review.p90_minutes' => self::rounded(Health::percentile($minutes, 0.9)),
            'review.returned' => $decisions->filter(static fn (ModerationDecision $d): bool => $d->decision === Outcome::Return)->count(),
            'review.removed' => $decisions->filter(static fn (ModerationDecision $d): bool => $d->decision === Outcome::Remove)->count(),
            // 08 §2 O4: must be 100%.
            'review.with_rule_share' => Health::share($against->filter(static fn (ModerationDecision $d): bool => $d->rule_code !== null)->count(), $against->count()),
            'review.held' => $held->count(),
            'review.held_fine_share' => Health::share($held->filter(static fn (ModerationDecision $d): bool => $d->decision === Outcome::Approve)->count(), $held->count()),
            'appeals.opened' => Appeal::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->count(),
            'appeals.decided' => $appeals->count(),
            // 08 §2 O4: under 15%.
            'appeals.overturned_share' => Health::share($appeals->filter(static fn (string $s): bool => $s === AppealStatus::Overturned->value)->count(), $appeals->count()),
            'reports.new' => Report::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->count(),
            'reports.handled' => $handled->count(),
            'reports.actioned_share' => Health::share($handled->filter(static fn (mixed $s): bool => $s === 'actioned')->count(), $handled->count()),
        ];
    }

    public function now(): array
    {
        return [
            'appeals.waiting' => Appeal::query()->where('status', AppealStatus::Open->value)->count(),
            'checks.waiting' => DecisionCheck::query()->where('status', CheckStatus::Open->value)->count(),
            'reports.waiting' => Report::query()->where('status', Report::OPEN)->count(),
        ];
    }

    private static function rounded(?float $minutes): ?float
    {
        return $minutes === null ? null : round($minutes, 1);
    }
}
