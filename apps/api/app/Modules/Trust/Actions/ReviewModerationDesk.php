<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Trust\Contracts\ReviewModeration;
use App\Modules\Trust\Contracts\StaffReview;
use App\Modules\Trust\Events\ReviewPublished;
use App\Modules\Trust\Models\Review;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The reviews queue's decisions (K-5-09). Each runs under a lock on the review, so two staff
 * members cannot decide it at once, and each is written to the audit log with what changed.
 */
final readonly class ReviewModerationDesk implements ReviewModeration
{
    public function __construct(
        private AuditLog $audit,
        private RuleCodes $rules,
        private ListingStates $ads,
    ) {}

    public function queue(string $queue, int $page, int $perPage): array
    {
        $query = match ($queue) {
            'reported' => Review::query()->where('status', Review::PUBLISHED)->whereNotNull('reported_at')->orderBy('reported_at')->orderBy('id'),
            'hidden' => Review::query()->where('status', Review::HIDDEN)->orderByDesc('decided_at')->orderByDesc('id'),
            default => Review::query()->where('status', Review::HELD)->orderBy('created_at')->orderBy('id'),
        };
        $list = $query->paginate(max(1, $perPage), page: max(1, $page));
        /** @var list<Review> $reviews */
        $reviews = $list->items();

        return [
            'rows' => array_map(static fn (Review $review): StaffReview => new StaffReview(
                publicId: $review->public_id,
                rating: $review->rating,
                tags: $review->tags ?? [],
                body: $review->body,
                textScript: $review->text_script,
                status: $review->status,
                holdReason: $review->hold_reason,
                ruleCode: $review->rule_code,
                reportCount: $review->report_count,
                reportedAt: $review->reported_at,
                sellerReply: $review->seller_reply,
                evidenceKind: $review->evidence_kind,
                listingId: $review->listing_id,
                sellerId: $review->seller_id,
                reviewerId: $review->reviewer_id,
                createdAt: $review->created_at,
                decidedAt: $review->decided_at,
            ), $reviews),
            'page' => (int) $list->currentPage(),
            'last_page' => (int) $list->lastPage(),
            'total' => (int) $list->total(),
            'counts' => [
                'held' => Review::query()->where('status', Review::HELD)->count(),
                'reported' => Review::query()->where('status', Review::PUBLISHED)->whereNotNull('reported_at')->count(),
                'hidden' => Review::query()->where('status', Review::HIDDEN)->count(),
            ],
        ];
    }

    public function publish(string $publicId, int $staffId): void
    {
        DB::transaction(function () use ($publicId, $staffId): void {
            $review = $this->locked($publicId);
            if ($review->status === Review::PUBLISHED) {
                throw new ApiException('review_decided', 'trust::reviews.errors.decided', 409);
            }
            $before = ['status' => $review->status, 'rule_code' => $review->rule_code];
            $review->update(['status' => Review::PUBLISHED, 'hold_reason' => null, 'rule_code' => null, 'reported_at' => null, 'decided_by' => $staffId, 'decided_at' => now()]);
            $this->audit->record('trust.review.published', 'review', $review->id, before: $before, after: ['status' => Review::PUBLISHED], actor: Actor::staff($staffId));
            // The seller hears of it once: when a held review goes up, not when a hidden one comes back.
            if ($before['status'] === Review::HELD) {
                $ad = $this->ads->findById($review->listing_id);
                event(new ReviewPublished((int) $review->id, $review->seller_id, $review->listing_id, $ad->publicId ?? '', $ad->title ?? '', $review->rating));
            }
        });
    }

    public function hide(string $publicId, string $ruleCode, string $reason, int $staffId): void
    {
        $rule = $this->rules->find($ruleCode);
        if ($rule === null || $rule->group !== 'R' || ! $rule->active) {
            throw ValidationException::withMessages(['rule_code' => trans('trust::reviews.errors.rule')]);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => trans('validation.required', ['attribute' => 'reason'])]);
        }
        DB::transaction(function () use ($publicId, $rule, $reason, $staffId): void {
            $review = $this->locked($publicId);
            if ($review->status === Review::HIDDEN) {
                throw new ApiException('review_decided', 'trust::reviews.errors.decided', 409);
            }
            $before = ['status' => $review->status];
            $review->update(['status' => Review::HIDDEN, 'rule_code' => $rule->code, 'reported_at' => null, 'decided_by' => $staffId, 'decided_at' => now()]);
            $this->audit->record('trust.review.hidden', 'review', $review->id, before: $before, after: ['status' => Review::HIDDEN, 'rule_code' => $rule->code], reason: $reason, actor: Actor::staff($staffId));
        });
    }

    public function keep(string $publicId, int $staffId): void
    {
        DB::transaction(function () use ($publicId, $staffId): void {
            $review = $this->locked($publicId);
            if ($review->status !== Review::PUBLISHED || $review->reported_at === null) {
                throw new ApiException('review_decided', 'trust::reviews.errors.decided', 409);
            }
            $review->update(['reported_at' => null, 'decided_by' => $staffId, 'decided_at' => now()]);
            $this->audit->record('trust.review.kept', 'review', $review->id, before: ['reports' => $review->report_count], after: ['reported' => false], actor: Actor::staff($staffId));
        });
    }

    private function locked(string $publicId): Review
    {
        return Review::query()->where('public_id', $publicId)->lockForUpdate()->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }
}
