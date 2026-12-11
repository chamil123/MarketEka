<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Trust\Contracts\CheckKind;
use App\Modules\Trust\Contracts\CheckStatus;
use App\Modules\Trust\Contracts\DecisionChecks;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Models\DecisionCheck;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EloquentDecisionChecks implements DecisionChecks
{
    /** Shortest reason a staff member gives for undoing a decision. */
    private const int NOTE_MIN = 10;

    public function __construct(
        private readonly ListingStates $states,
        private readonly ListingLifecycle $lifecycle,
        private readonly Moderation $moderation,
        private readonly AuditLog $audit,
        private readonly EloquentSanctions $sanctions,
    ) {}

    public function waitingList(TableQuery $query): TableResult
    {
        $checks = DecisionCheck::query()->with('decision')->where('status', CheckStatus::Open->value);
        $kind = CheckKind::tryFrom((string) $query->filter('kind'));
        if ($kind !== null) {
            $checks->where('kind', $kind->value);
        }
        $query->applySort($checks, ['created_at' => 'created_at']);

        return $query->paginate($checks, function (DecisionCheck $check): array {
            $ad = $this->states->findById($check->listing_id);

            return [
                'id' => $check->id,
                'kind' => $check->kind->value,
                'listing_id' => $check->listing_id,
                'listing' => $ad->publicId ?? '',
                'title' => $ad->title ?? '',
                'rule_code' => $check->decision->rule_code,
                'decided_by' => $check->original_staff_id,
                'created_at' => $check->created_at->toIso8601ZuluString(),
            ];
        });
    }

    public function waiting(): int
    {
        return DecisionCheck::query()->where('status', CheckStatus::Open->value)->count();
    }

    public function find(int $checkId): ?array
    {
        $check = DecisionCheck::query()->with('decision')->find($checkId);
        if ($check === null) {
            return null;
        }
        $ad = $this->states->findById($check->listing_id);
        $decision = $check->decision;

        return [
            'id' => $check->id,
            'kind' => $check->kind->value,
            'status' => $check->status->value,
            'note' => $check->note,
            'checked_by' => $check->checked_by,
            'created_at' => $check->created_at->toIso8601ZuluString(),
            'checked_at' => $check->checked_at?->toIso8601ZuluString(),
            'listing_id' => $check->listing_id,
            'listing' => $ad->publicId ?? '',
            'title' => $ad->title ?? '',
            'listing_status' => $ad?->status->value ?? 'deleted',
            'decision' => [
                'outcome' => $decision->decision->value,
                'rule_code' => $decision->rule_code,
                'note_to_seller' => $decision->note_to_seller,
                'internal_note' => $decision->internal_note,
                'staff_id' => $decision->staff_id,
                'at' => $decision->created_at->toIso8601ZuluString(),
            ],
        ];
    }

    public function confirm(int $checkId, int $staffId, ?string $note = null): void
    {
        $note = $note === null ? null : Text::normalize($note);
        DB::transaction(function () use ($checkId, $staffId, $note): void {
            $check = $this->openCheck($checkId, $staffId);
            $this->close($check, CheckStatus::Confirmed, $staffId, $note === '' ? null : $note);
            $this->audit->record('trust.check.confirmed', 'check', $check->id, before: ['status' => CheckStatus::Open->value], after: ['status' => CheckStatus::Confirmed->value, 'kind' => $check->kind->value], reason: $note === '' ? null : $note, actor: Actor::staff($staffId));
        });
    }

    public function reverse(int $checkId, int $staffId, string $note, ?string $ruleCode = null): void
    {
        $note = Text::normalize($note);
        if (Text::length($note) < self::NOTE_MIN) {
            throw ValidationException::withMessages(['note' => __('trust::errors.note_required')]);
        }

        DB::transaction(function () use ($checkId, $staffId, $note, $ruleCode): void {
            $check = $this->openCheck($checkId, $staffId);
            $ad = $this->states->findById($check->listing_id) ?? throw new ApiException('not_found', 'errors.not_found', 404);
            // Closed first, so the listener that closes checks of ads that moved on leaves it be.
            $this->close($check, CheckStatus::Reversed, $staffId, $note);

            if ($check->kind === CheckKind::SecondReview) {
                $this->lifecycle->reinstate($ad->publicId, $staffId, $note);
                // Not confirmed: the suspension it caused is lifted and no strike stays (MODERATION.md §4).
                $this->sanctions->undoDecision($check->decision_id, $staffId, $note);
            } else {
                // A sampled ad that should not be live: removed with a rule, like any removal (and recorded).
                $this->moderation->remove($ad->publicId, $staffId, (string) $ruleCode, $note);
            }
            $this->audit->record('trust.check.reversed', 'check', $check->id, before: ['status' => CheckStatus::Open->value], after: ['status' => CheckStatus::Reversed->value, 'kind' => $check->kind->value], reason: $note, actor: Actor::staff($staffId));
        });
    }

    /** @throws ApiException */
    private function openCheck(int $checkId, int $staffId): DecisionCheck
    {
        $check = DecisionCheck::query()->whereKey($checkId)->lockForUpdate()->first() ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if ($check->status !== CheckStatus::Open) {
            throw new ApiException('check_done', 'trust::errors.check_done', 409);
        }
        if ($check->original_staff_id === $staffId) {
            throw new ApiException('check_own_decision', 'trust::errors.check_own_decision', 403);
        }

        return $check;
    }

    private function close(DecisionCheck $check, CheckStatus $status, ?int $staffId, ?string $note): void
    {
        $check->forceFill(['status' => $status, 'checked_by' => $staffId, 'note' => $note, 'checked_at' => now()])->save();
    }
}
