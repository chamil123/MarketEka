<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Trust\Contracts\AppealStatus;
use App\Modules\Trust\Contracts\LegalRequestKind;
use App\Modules\Trust\Contracts\Outcome;
use App\Modules\Trust\Contracts\SanctionType;
use App\Modules\Trust\Contracts\TransparencyFigures;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\LegalRequest;
use App\Modules\Trust\Models\ModerationDecision;
use App\Modules\Trust\Models\Report;
use App\Modules\Trust\Models\Review;
use App\Modules\Trust\Models\Sanction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Moderation's counts for the transparency note (K-5-19). See TransparencyFigures. */
final class TrustTransparency implements TransparencyFigures
{
    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $decisions = self::counts(self::within(ModerationDecision::query()->whereNotNull('staff_id'), 'created_at', $from, $to), 'decision');
        $rules = [];
        $byRule = self::within(ModerationDecision::query()->whereNotNull('staff_id')->whereNotNull('rule_code'), 'created_at', $from, $to)
            ->whereIn('decision', [Outcome::Return->value, Outcome::Remove->value])
            ->selectRaw('rule_code, decision, count(*) as total')->groupBy('rule_code', 'decision')->toBase()->get();
        foreach ($byRule as $row) {
            $code = (string) $row->rule_code;
            $rules[$code] ??= ['code' => $code, 'returned' => 0, 'removed' => 0];
            $rules[$code][(string) $row->decision === Outcome::Remove->value ? 'removed' : 'returned'] += (int) $row->total;
        }
        $rules = array_values($rules);
        usort($rules, static fn (array $a, array $b): int => [$b['returned'] + $b['removed'], $a['code']] <=> [$a['returned'] + $a['removed'], $b['code']]);

        $appeals = self::counts(self::within(Appeal::query()->whereNotNull('decided_at'), 'decided_at', $from, $to), 'status');
        $reports = self::counts(self::within(Report::query()->whereNotNull('handled_at'), 'handled_at', $from, $to), 'status');
        $sanctions = self::counts(self::within(Sanction::query(), 'created_at', $from, $to), 'type');
        $legal = self::counts(self::within(LegalRequest::query(), 'received_at', $from, $to), 'kind');

        return [
            'decisions' => [
                'approved' => $decisions[Outcome::Approve->value] ?? 0,
                'returned' => $decisions[Outcome::Return->value] ?? 0,
                'removed' => $decisions[Outcome::Remove->value] ?? 0,
                'by_rules' => self::within(ModerationDecision::query()->whereNull('staff_id')->where('decision', Outcome::Approve->value), 'created_at', $from, $to)->count(),
            ],
            'rules' => $rules,
            'appeals' => [
                'opened' => self::within(Appeal::query(), 'created_at', $from, $to)->count(),
                'upheld' => $appeals[AppealStatus::Upheld->value] ?? 0,
                'overturned' => $appeals[AppealStatus::Overturned->value] ?? 0,
            ],
            'reports' => [
                'received' => self::within(Report::query(), 'created_at', $from, $to)->count(),
                'actioned' => $reports['actioned'] ?? 0,
                'dismissed' => $reports['dismissed'] ?? 0,
            ],
            'accounts' => [
                'warning' => $sanctions[SanctionType::Warning->value] ?? 0,
                'posting_block' => $sanctions[SanctionType::PostingBlock->value] ?? 0,
                'suspension' => $sanctions[SanctionType::Suspension->value] ?? 0,
                'ban' => $sanctions[SanctionType::Ban->value] ?? 0,
                'lifted' => self::within(Sanction::query()->whereNotNull('lifted_at'), 'lifted_at', $from, $to)->count(),
            ],
            'legal' => [
                'disclosure' => $legal[LegalRequestKind::Disclosure->value] ?? 0,
                'takedown' => $legal[LegalRequestKind::Takedown->value] ?? 0,
                'preservation' => $legal[LegalRequestKind::Preservation->value] ?? 0,
            ],
            'reviews' => [
                'hidden' => self::within(Review::query()->where('status', Review::HIDDEN)->whereNotNull('decided_at'), 'decided_at', $from, $to)->count(),
            ],
        ];
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $rows
     * @return Builder<T>
     */
    private static function within(Builder $rows, string $column, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $rows->where($column, '>=', $from)->where($column, '<', $to);
    }

    /**
     * How many rows hold each value of a column.
     *
     * @template T of Model
     *
     * @param  Builder<T>  $rows
     * @return array<string, int>
     */
    private static function counts(Builder $rows, string $column): array
    {
        $counts = [];
        foreach ($rows->selectRaw("{$column} as value, count(*) as total")->groupBy($column)->toBase()->get() as $row) {
            $counts[(string) $row->value] = (int) $row->total;
        }

        return $counts;
    }
}
