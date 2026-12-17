<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Catalogue\Contracts\RuleCodeData;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Trust\Contracts\ReviewModeration;
use App\Modules\Trust\Contracts\StaffReview;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Script;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reviews (K-5-09, TRS-06): the ones held by a check, the ones members reported, and the hidden
 * ones. Staff publish a held review, keep a reported one, or hide one under a review rule (R01–R04)
 * with a reason; a hidden one may be published again. Nobody here changes what a member wrote or the
 * stars they gave (BR6). Read and decided with reports.handle, like members' reports [A].
 */
final class ReviewsController
{
    public function __construct(
        private readonly ReviewModeration $reviews,
        private readonly ListingStates $ads,
        private readonly Members $members,
        private readonly RuleCodes $rules,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $locale = Locale::current();
        $queue = (string) $request->query('queue', 'held');
        $queue = in_array($queue, ReviewModeration::QUEUES, true) ? $queue : 'held';
        $list = $this->reviews->queue($queue, max(1, (int) $request->query('page', 1)), 25);
        $rules = array_values(array_filter($this->rules->all(), static fn (RuleCodeData $rule): bool => $rule->group === 'R' && $rule->active));
        $titles = [];
        foreach ($rules as $rule) {
            $titles[$rule->code] = $rule->title($locale);
        }

        return Inertia::render('moderation/Reviews', [
            'queue' => $queue,
            'counts' => $list['counts'],
            'reviews' => [
                'rows' => array_map(fn (StaffReview $review): array => $this->row($review, $titles), $list['rows']),
                'page' => $list['page'],
                'last_page' => $list['last_page'],
                'total' => $list['total'],
            ],
            'rules' => array_map(static fn (RuleCodeData $rule): array => [
                'code' => $rule->code,
                'group' => $rule->groupName($locale),
                'title' => $rule->title($locale),
                'explanation' => $rule->explanation($locale),
                'fix_hint' => null,
                'severity' => $rule->severity->value,
            ], $rules),
            'urls' => [
                'queues' => array_combine(ReviewModeration::QUEUES, array_map(
                    static fn (string $name): string => route('backoffice.moderation.reviews.index', ['queue' => $name], false),
                    ReviewModeration::QUEUES,
                )),
                'page' => route('backoffice.moderation.reviews.index', ['queue' => $queue], false),
            ],
        ]);
    }

    public function publish(Request $request, string $id): RedirectResponse
    {
        return $this->decide($request, 'published', fn (int $staffId) => $this->reviews->publish($id, $staffId));
    }

    public function keep(Request $request, string $id): RedirectResponse
    {
        return $this->decide($request, 'kept', fn (int $staffId) => $this->reviews->keep($id, $staffId));
    }

    public function hide(Request $request, string $id): RedirectResponse
    {
        $rule = (string) $request->input('rule_code', '');
        $reason = (string) $request->input('reason', '');

        return $this->decide($request, 'hidden', fn (int $staffId) => $this->reviews->hide($id, $rule, $reason, $staffId));
    }

    /**
     * @param  array<string, string>  $titles  rule code => title in the staff member's language
     * @return array<string, mixed>
     */
    private function row(StaffReview $review, array $titles): array
    {
        $ad = $this->ads->findById($review->listingId);
        $seller = $this->members->find($review->sellerId);
        $reviewer = $review->reviewerId === null ? null : $this->members->find($review->reviewerId);

        return [
            'id' => $review->publicId,
            'rating' => $review->rating,
            'tags' => array_map(static fn (string $tag): string => (string) trans("trust::reviews.tags.{$tag}"), $review->tags),
            'body' => $review->body,
            'lang' => $review->textScript === null ? null : Script::tryFrom($review->textScript)?->locale()?->value,
            'status' => $review->status,
            'hold' => $review->holdReason === null ? null : (string) trans("trust::reviews.holds.{$review->holdReason}"),
            'rule' => $review->ruleCode === null ? null : ['code' => $review->ruleCode, 'title' => $titles[$review->ruleCode] ?? $review->ruleCode],
            'reports' => $review->reportCount,
            'reported_at' => $review->reportedAt === null ? null : $this->times->dateTime($review->reportedAt),
            'reply' => $review->sellerReply,
            'evidence' => $review->evidenceKind,
            'written_at' => $review->createdAt === null ? '' : $this->times->dateTime($review->createdAt),
            'decided_at' => $review->decidedAt === null ? null : $this->times->dateTime($review->decidedAt),
            'ad' => $ad === null ? null : ['title' => $ad->title, 'url' => route('backoffice.moderation.show', $ad->publicId, false)],
            'seller' => $seller === null ? null : ['name' => $seller->displayName ?? '', 'url' => route('backoffice.members.show', $seller->publicId, false)],
            'reviewer' => $reviewer === null ? null : ['name' => $reviewer->displayName ?? '', 'url' => route('backoffice.members.show', $reviewer->publicId, false)],
            'urls' => [
                'publish' => route('backoffice.moderation.reviews.publish', $review->publicId, false),
                'keep' => route('backoffice.moderation.reviews.keep', $review->publicId, false),
                'hide' => route('backoffice.moderation.reviews.hide', $review->publicId, false),
            ],
        ];
    }

    /** @param  Closure(int): void  $decision */
    private function decide(Request $request, string $outcome, Closure $decision): RedirectResponse
    {
        $staff = CurrentStaff::of($request) ?? abort(403);

        try {
            $decision($staff->id);
        } catch (ApiException $e) {
            if (! in_array($e->errorCode, ['review_decided', 'not_found'], true)) {
                throw $e;
            }

            return back()->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return back()->with('status', ['tone' => 'success', 'message' => (string) __("backoffice::moderation.reviews.done.{$outcome}")]);
    }
}
