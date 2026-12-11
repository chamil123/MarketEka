<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Trust\Contracts\AppealStatus;
use App\Modules\Trust\Contracts\CheckStatus;
use App\Modules\Trust\Contracts\LegalRequestStatus;
use App\Modules\Trust\Contracts\SanctionType;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\DecisionCheck;
use App\Modules\Trust\Models\LegalRequest;
use App\Modules\Trust\Models\LegalRequestTarget;
use App\Modules\Trust\Models\ModerationDecision;
use App\Modules\Trust\Models\Report;
use App\Modules\Trust\Models\RiskEvent;
use App\Modules\Trust\Models\Sanction;
use App\Shared\Retention\Holds;
use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The safety records' periods (K-4-19; 11 §8), and what they hold.
 *
 * - reports: 3 years after they were made, once closed.
 * - moderation_decisions: 3 years, with their appeals and second looks; a sanction that named a
 *   decision keeps its own period and forgets the decision. One with an open appeal or second
 *   look waits.
 * - risk_events: 12 months.
 * - sanctions: 5 years after they ended or were lifted; a warning, which does not end, 5 years
 *   after it was given. A ban or suspension still in force is never removed.
 * - legal_requests: 7 years after they were answered or refused, with what they named; never
 *   while their hold lasts (K-4-20).
 *
 * A member a legal hold keeps loses none of these while it lasts: reports about them, decisions on
 * their ads and their sanctions. What these records hold past other periods is TrustHolds.
 */
final readonly class TrustRetention implements RetentionTask
{
    public function __construct(private Holds $holds) {}

    public function rules(): array
    {
        return [
            'reports' => fn (): int => Retention::delete(Report::query()->where('status', '!=', Report::OPEN)->where('created_at', '<', Retention::before('reports'))->whereNotIn('subject_id', $this->holds->members())),
            'moderation_decisions' => fn (): int => $this->forgetDecisions(),
            'risk_events' => static fn (): int => Retention::delete(RiskEvent::query()->where('created_at', '<', Retention::before('risk_events'))),
            'sanctions' => fn (): int => Retention::delete(self::endedSanctions()->whereNotIn('user_id', $this->holds->members())),
            'legal_requests' => static fn (): int => self::forgetLegalRequests(),
        ];
    }

    private function forgetDecisions(): int
    {
        $before = Retention::before('moderation_decisions');
        $count = 0;
        ModerationDecision::query()->where('created_at', '<', $before)
            ->whereNotIn('seller_id', $this->holds->members())
            ->whereNotIn('id', Appeal::query()->where('status', AppealStatus::Open->value)->select('decision_id'))
            ->whereNotIn('id', DecisionCheck::query()->where('status', CheckStatus::Open->value)->select('decision_id'))
            ->select('id')
            ->chunkById(500, static function (Collection $decisions) use (&$count, $before): void {
                $ids = $decisions->pluck('id')->all();
                $count += DB::transaction(static function () use ($ids, $before): int {
                    Appeal::query()->whereIn('decision_id', $ids)->delete();
                    DecisionCheck::query()->whereIn('decision_id', $ids)->delete();
                    Sanction::query()->whereIn('decision_id', $ids)->update(['decision_id' => null]);

                    // The decision record is append-only; past its period is the one way out.
                    return ModerationDecision::query()->whereIn('id', $ids)->expire('created_at', $before);
                });
            });

        return $count;
    }

    private static function forgetLegalRequests(): int
    {
        $count = 0;
        LegalRequest::query()->where('status', '!=', LegalRequestStatus::Open->value)
            ->where('handled_at', '<', Retention::before('legal_requests'))
            ->where(static fn (Builder $query) => $query->whereNull('hold_until')->orWhere('hold_until', '<=', now()))
            ->select('id')
            ->chunkById(200, static function (Collection $requests) use (&$count): void {
                $ids = $requests->pluck('id')->all();
                $count += DB::transaction(static function () use ($ids): int {
                    LegalRequestTarget::query()->whereIn('legal_request_id', $ids)->delete();

                    return LegalRequest::query()->whereIn('id', $ids)->delete();
                });
            });

        return $count;
    }

    /** @return Builder<Sanction> */
    private static function endedSanctions(): Builder
    {
        $before = Retention::before('sanctions');

        return Sanction::query()->where(static function (Builder $query) use ($before): void {
            $query->where('lifted_at', '<', $before)
                ->orWhere(static fn (Builder $ended) => $ended->whereNull('lifted_at')->whereNotNull('ends_at')->where('ends_at', '<', $before))
                ->orWhere(static fn (Builder $warning) => $warning->whereNull('lifted_at')->where('type', SanctionType::Warning->value)->where('starts_at', '<', $before));
        });
    }
}
