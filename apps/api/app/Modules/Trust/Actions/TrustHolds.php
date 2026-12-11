<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Trust\Contracts\AppealStatus;
use App\Modules\Trust\Contracts\CheckStatus;
use App\Modules\Trust\Contracts\LegalTarget;
use App\Modules\Trust\Contracts\ReportTarget;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\DecisionCheck;
use App\Modules\Trust\Models\LegalRequest;
use App\Modules\Trust\Models\LegalRequestTarget;
use App\Modules\Trust\Models\Report;
use App\Shared\Retention\Holds;
use App\Shared\Retention\HoldsRecords;
use Illuminate\Database\Eloquent\Builder;

/**
 * What safety cases and legal requests hold past their periods (K-4-19; 11 §7 "messages in a
 * reported conversation are held until the case closes", §16 point 5).
 *
 * - A conversation or an ad under an open report, and an ad with an open appeal or second look.
 * - What a legal request names, while its hold lasts (K-4-20): a conversation, an ad, or a member
 *   held whole.
 *
 * The retention rules ask Holds, never Trust.
 */
final readonly class TrustHolds implements HoldsRecords
{
    public function held(string $type, array $ids): array
    {
        [$target, $legal] = match ($type) {
            Holds::CONVERSATION => [ReportTarget::Conversation, LegalTarget::Conversation],
            Holds::LISTING => [ReportTarget::Ad, LegalTarget::Ad],
            default => [null, null],
        };
        if ($target === null || $legal === null || $ids === []) {
            return [];
        }
        $held = [
            ...Report::query()->where('status', Report::OPEN)->where('target_type', $target->value)->whereIn('target_id', $ids)->pluck('target_id')->all(),
            ...self::legal($legal)->whereIn('target_id', $ids)->pluck('target_id')->all(),
        ];
        if ($target === ReportTarget::Ad) {
            $held = [
                ...$held,
                ...Appeal::query()->where('status', AppealStatus::Open->value)->whereIn('listing_id', $ids)->pluck('listing_id')->all(),
                ...DecisionCheck::query()->where('status', CheckStatus::Open->value)->whereIn('listing_id', $ids)->pluck('listing_id')->all(),
            ];
        }

        return array_values(array_unique(array_map(intval(...), $held)));
    }

    public function members(): array
    {
        return array_values(array_unique(array_map(intval(...), self::legal(LegalTarget::Member)->pluck('target_id')->all())));
    }

    /**
     * What legal requests name of this kind, while their hold lasts.
     *
     * @return Builder<LegalRequestTarget>
     */
    private static function legal(LegalTarget $type): Builder
    {
        return LegalRequestTarget::query()->where('target_type', $type->value)
            ->whereIn('legal_request_id', LegalRequest::query()->holding()->select('id'));
    }
}
