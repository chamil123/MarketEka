<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingState;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Trust\Contracts\Appeals;
use App\Modules\Trust\Contracts\AppealStatus;
use App\Modules\Trust\Contracts\Outcome;
use App\Modules\Trust\Contracts\SellerAppeal;
use App\Modules\Trust\Events\AppealDecided;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\ModerationDecision;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EloquentAppeals implements Appeals
{
    /** Shortest and longest appeal a seller writes, in letters. */
    private const int TEXT_MIN = 20;

    private const int TEXT_MAX = 1000;

    /** Shortest note a staff member writes for the seller (as for a return or removal). */
    private const int NOTE_MIN = 10;

    public function __construct(
        private readonly ListingStates $states,
        private readonly ListingLifecycle $lifecycle,
        private readonly RuleCodes $rules,
        private readonly AuditLog $audit,
        private readonly EloquentSanctions $sanctions,
    ) {}

    public function forSeller(string $publicId, int $sellerId): ?SellerAppeal
    {
        $ad = $this->states->find($publicId);
        if ($ad === null || $ad->sellerId !== $sellerId) {
            return null;
        }
        $decision = ModerationDecision::query()->where('listing_id', $ad->listingId)->orderByDesc('id')->first();
        $appeal = $decision === null ? null : Appeal::query()->where('decision_id', $decision->id)->first();
        if ($appeal !== null) {
            return new SellerAppeal(false, null, null, $appeal->status, $appeal->text, $appeal->created_at, $appeal->decided_at, $appeal->outcome_note);
        }

        $closed = $this->closedBecause($ad, $decision);
        $until = $decision?->created_at->addDays(self::days());

        return new SellerAppeal($closed === null, $closed === null ? $until : null, $closed);
    }

    public function send(string $publicId, int $sellerId, string $text): SellerAppeal
    {
        $state = $this->forSeller($publicId, $sellerId) ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if (! $state->canAppeal) {
            throw new ApiException('appeal_not_allowed', 'trust::errors.appeal_'.($state->closedBecause ?? 'sent'), 409);
        }
        $text = Text::normalize($text);
        if (Text::length($text) < self::TEXT_MIN || Text::length($text) > self::TEXT_MAX) {
            throw ValidationException::withMessages(['text' => __('trust::errors.appeal_text', ['min' => self::TEXT_MIN, 'max' => self::TEXT_MAX])]);
        }

        $ad = $this->states->find($publicId);
        $decision = ModerationDecision::query()->where('listing_id', $ad?->listingId)->orderByDesc('id')->firstOrFail();
        try {
            $appeal = Appeal::query()->create([
                'decision_id' => $decision->id,
                'listing_id' => $decision->listing_id,
                'user_id' => $sellerId,
                'original_staff_id' => (int) $decision->staff_id,
                'text' => $text,
                'status' => AppealStatus::Open,
                'created_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new ApiException('appeal_not_allowed', 'trust::errors.appeal_sent', 409);
        }
        $this->audit->record('trust.appeal.sent', 'appeal', $appeal->id, after: ['listing_id' => $appeal->listing_id, 'decision_id' => $appeal->decision_id], actor: Actor::user($sellerId));

        return new SellerAppeal(false, null, null, $appeal->status, $appeal->text, $appeal->created_at);
    }

    public function waitingList(TableQuery $query): TableResult
    {
        $appeals = Appeal::query()->with('decision')->where('status', AppealStatus::Open->value);
        $query->applySort($appeals, ['sent_at' => 'created_at']);

        return $query->paginate($appeals, function (Appeal $appeal): array {
            $ad = $this->states->findById($appeal->listing_id);

            return [
                'id' => $appeal->id,
                'listing_id' => $appeal->listing_id,
                'listing' => $ad->publicId ?? '',
                'title' => $ad->title ?? '',
                'decision' => $appeal->decision->decision->value,
                'rule_code' => $appeal->decision->rule_code,
                'decided_by' => $appeal->original_staff_id,
                'sent_at' => $appeal->created_at->toIso8601ZuluString(),
            ];
        });
    }

    public function waiting(): int
    {
        return Appeal::query()->where('status', AppealStatus::Open->value)->count();
    }

    public function find(int $appealId): ?array
    {
        $appeal = Appeal::query()->with('decision')->find($appealId);
        if ($appeal === null) {
            return null;
        }
        $ad = $this->states->findById($appeal->listing_id);
        $decision = $appeal->decision;

        return [
            'id' => $appeal->id,
            'status' => $appeal->status->value,
            'text' => $appeal->text,
            'sent_at' => $appeal->created_at->toIso8601ZuluString(),
            'decided_at' => $appeal->decided_at?->toIso8601ZuluString(),
            'outcome_note' => $appeal->outcome_note,
            'reviewed_by' => $appeal->reviewed_by,
            'listing_id' => $appeal->listing_id,
            'listing' => $ad->publicId ?? '',
            'title' => $ad->title ?? '',
            'seller_id' => $appeal->user_id,
            'decision' => [
                'outcome' => $decision->decision->value,
                'rule_code' => $decision->rule_code,
                'note_to_seller' => $decision->note_to_seller,
                'internal_note' => $decision->internal_note,
                'staff_id' => (int) $decision->staff_id,
                'at' => $decision->created_at->toIso8601ZuluString(),
            ],
        ];
    }

    public function uphold(int $appealId, int $staffId, string $note): void
    {
        $note = self::note($note);
        DB::transaction(function () use ($appealId, $staffId, $note): void {
            $appeal = $this->openAppeal($appealId, $staffId);
            $this->close($appeal, AppealStatus::Upheld, $staffId, $note);
            $this->audit->record('trust.appeal.upheld', 'appeal', $appeal->id, before: ['status' => AppealStatus::Open->value], after: ['status' => AppealStatus::Upheld->value], reason: $note, actor: Actor::staff($staffId));
            event(new AppealDecided($appeal->id, $appeal->listing_id, $appeal->user_id, upheld: true));
        });
    }

    public function overturn(int $appealId, int $staffId, string $note): void
    {
        $note = self::note($note);
        $appeal = $this->openAppeal($appealId, $staffId);
        $ad = $this->states->findById($appeal->listing_id);
        if ($ad === null || ! $ad->status->canBeReinstated()) {
            // The seller fixed or deleted it meanwhile: nothing is left to decide.
            $this->close($appeal, AppealStatus::Withdrawn, null, null);

            throw new ApiException('appeal_decided', 'trust::errors.appeal_decided', 409);
        }

        DB::transaction(function () use ($appealId, $staffId, $note, $ad): void {
            $appeal = $this->openAppeal($appealId, $staffId);
            // Closed first, so the listener that withdraws appeals of ads that moved on leaves it be.
            $this->close($appeal, AppealStatus::Overturned, $staffId, $note);
            $this->lifecycle->reinstate($ad->publicId, $staffId, $note);
            // Its strike goes, and what the decision caused by itself is lifted (data/policy APPEALS).
            $this->sanctions->undoDecision($appeal->decision_id, $staffId, $note);
            $this->audit->record('trust.appeal.overturned', 'appeal', $appeal->id, before: ['status' => AppealStatus::Open->value], after: ['status' => AppealStatus::Overturned->value], reason: $note, actor: Actor::staff($staffId));
            event(new AppealDecided($appeal->id, $appeal->listing_id, $appeal->user_id, upheld: false));
        });
    }

    /**
     * Why the ad's last decision cannot be appealed now, or null when it can.
     */
    private function closedBecause(ListingState $ad, ?ModerationDecision $decision): ?string
    {
        $stands = match ($decision?->decision) {
            Outcome::Return => $ad->status === ListingStatus::Returned,
            Outcome::Remove => $ad->status === ListingStatus::Removed,
            default => false,
        };
        if ($decision === null || $decision->staff_id === null || ! $stands) {
            return 'none';
        }
        if ($decision->rule_code !== null && $this->rules->find($decision->rule_code)?->appealable === false) {
            return 'rule';
        }
        if ($decision->created_at->addDays(self::days())->isPast()) {
            return 'expired';
        }

        return null;
    }

    /** @throws ApiException */
    private function openAppeal(int $appealId, int $staffId): Appeal
    {
        $appeal = Appeal::query()->whereKey($appealId)->lockForUpdate()->first() ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if ($appeal->status !== AppealStatus::Open) {
            throw new ApiException('appeal_decided', 'trust::errors.appeal_decided', 409);
        }
        if ($appeal->original_staff_id === $staffId) {
            throw new ApiException('appeal_own_decision', 'trust::errors.appeal_own_decision', 403);
        }

        return $appeal;
    }

    private function close(Appeal $appeal, AppealStatus $status, ?int $staffId, ?string $note): void
    {
        $appeal->forceFill(['status' => $status, 'reviewed_by' => $staffId, 'outcome_note' => $note, 'decided_at' => now()])->save();
    }

    /** @throws ValidationException */
    private static function note(string $note): string
    {
        $note = Text::normalize($note);
        if (Text::length($note) < self::NOTE_MIN) {
            throw ValidationException::withMessages(['note' => __('trust::errors.note_required')]);
        }

        return $note;
    }

    private static function days(): int
    {
        return max(1, (int) config('moderation.appeal_days', 14));
    }
}
