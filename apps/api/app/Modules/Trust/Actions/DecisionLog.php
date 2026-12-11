<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Listings\Contracts\SubmittedAd;
use App\Modules\Trust\Contracts\CheckKind;
use App\Modules\Trust\Contracts\CheckStatus;
use App\Modules\Trust\Contracts\Outcome;
use App\Modules\Trust\Contracts\RiskSignal;
use App\Modules\Trust\Contracts\RiskSignals;
use App\Modules\Trust\Models\DecisionCheck;
use App\Modules\Trust\Models\ModerationDecision;
use App\Shared\I18n\Text;

/**
 * Writes `moderation_decisions` (K-2-19): who decided what about an ad, under which rule, from
 * which queue and after how long, with what the risk rules had found. It also opens the second
 * looks a decision needs: a removal under a severe rule, and a sample of approvals by the rules;
 * and it hands staff returns and removals to the sanctions, for strikes (K-2-21).
 */
final class DecisionLog
{
    public function __construct(
        private readonly RiskSignals $signals,
        private readonly RuleCodes $rules,
        private readonly EloquentSanctions $sanctions,
    ) {}

    /**
     * @param  SubmittedAd|null  $waiting  the ad as it waited for review, read before the decision; null when it was not waiting
     */
    public function record(int $listingId, int $sellerId, ?SubmittedAd $waiting, Outcome $outcome, ?int $staffId, ?string $ruleCode = null, ?string $note = null, ?string $internalNote = null): ModerationDecision
    {
        $found = $waiting === null ? [] : $this->signals->of($listingId, $waiting->sentAt);
        $internalNote = $internalNote === null ? null : Text::normalize($internalNote);

        $decision = ModerationDecision::query()->create([
            'listing_id' => $listingId,
            'seller_id' => $sellerId,
            'queue' => $waiting?->queue?->value,
            'decision' => $outcome,
            'rule_code' => $outcome === Outcome::Approve ? null : $ruleCode,
            'note_to_seller' => $note === null ? null : Text::normalize($note),
            'internal_note' => $internalNote === '' ? null : $internalNote,
            'staff_id' => $staffId,
            'risk_signals' => array_map(static fn (RiskSignal $signal): array => ['rule' => $signal->rule->value, 'rule_code' => $signal->ruleCode], $found),
            'seconds_in_queue' => $waiting === null ? null : max(0, (int) $waiting->sentAt->diffInSeconds(now())),
            'created_at' => now(),
        ]);

        if ($staffId !== null && $outcome === Outcome::Remove && $this->needsSecondReview($ruleCode)) {
            $this->openCheck($decision, CheckKind::SecondReview, $staffId);
        }
        if ($staffId === null && $outcome === Outcome::Approve && self::sampled()) {
            $this->openCheck($decision, CheckKind::Sample, null);
        }
        // Strikes and the suspension after a severe removal (K-2-21).
        $this->sanctions->afterDecision($decision);

        return $decision;
    }

    private function needsSecondReview(?string $ruleCode): bool
    {
        $rule = $ruleCode === null ? null : $this->rules->find($ruleCode);

        return $rule !== null && in_array($rule->severity->value, (array) config('moderation.second_review_severities', ['severe']), true);
    }

    /** Whether this approval by the rules is one of the share a person checks afterwards. */
    private static function sampled(): bool
    {
        $percent = max(0, min(100, (int) config('moderation.sample_percent', 5)));

        return $percent > 0 && random_int(1, 100) <= $percent;
    }

    private function openCheck(ModerationDecision $decision, CheckKind $kind, ?int $originalStaffId): void
    {
        DecisionCheck::query()->create([
            'decision_id' => $decision->id,
            'listing_id' => $decision->listing_id,
            'kind' => $kind,
            'original_staff_id' => $originalStaffId,
            'status' => CheckStatus::Open,
            'created_at' => now(),
        ]);
    }
}
