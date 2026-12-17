<?php

declare(strict_types=1);

namespace App\Modules\Trust\Http\Controllers;

use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Trust\Actions\ReviewDesk;
use App\Modules\Trust\Http\Resources\ReviewView;
use App\Modules\Trust\Models\Review;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * A member's reviews (K-5-09, TRS-06; BR12; 09 §5.8 "Reviews I wrote"): those they wrote, the ads
 * they may still review, checking and writing one, deleting their own, the reviews of their own
 * ads with their answers, and reporting a review. While reviews are on.
 */
final readonly class MyReviewsController
{
    public function __construct(
        private ReviewDesk $desk,
        private ReviewView $view,
        private RuleCodes $rules,
    ) {}

    /**
     * The reviews the member wrote, the latest first (with whether each is on the site, waits for a
     * check, or was hidden and under which rule), and the ads they may still review: contacted
     * at least a day ago and within 90 days, not yet reviewed.
     */
    public function index(Request $request): JsonResponse
    {
        $memberId = self::member($request);
        $locale = Locale::current();
        $written = Review::query()->where('reviewer_id', $memberId)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();

        return response()->json([
            'data' => [
                'written' => $written->map(fn (Review $review): array => $this->mine($review, $locale))->values()->all(),
                /** @var list<array{ad: array{id: string, title: string}, seller: array{name: string|null}, contacted_at: string, via: 'chat'|'reveal'}> */
                'can_review' => array_map(fn (array $open): array => [
                    'ad' => ['id' => $open['ad']->publicId, 'title' => $open['ad']->title],
                    'seller' => ['name' => $this->view->name($open['ad']->sellerId)],
                    'contacted_at' => $open['proof']->at->toIso8601ZuluString(),
                    'via' => $open['proof']->kind,
                ], $this->desk->canReview($memberId)),
            ],
        ]);
    }

    /**
     * Whether the member may review this ad now, and what the form offers: the ad, its seller, the
     * words to tick, and the longest words allowed. Refused with why, as the API error.
     *
     * @throws ApiException not_found (404), review_own_ad, review_own_team, review_no_contact (403), review_exists (409), review_too_soon, review_too_late (422)
     */
    public function check(Request $request): JsonResponse
    {
        $data = $request->validate(['ad' => ['required', 'string', 'size:26']]);
        $memberId = self::member($request);
        $proof = $this->desk->mayReview($memberId, (string) $data['ad']);
        $locale = Locale::current();

        return response()->json(['data' => [
            /** @var array{id: string, title: string}|null */
            'ad' => $this->view->ad($proof->listingId),
            'seller' => ['name' => $this->view->name($proof->sellerId)],
            /** @var list<array{key: string, label: string}> */
            'tags' => array_map(static fn (string $tag): array => ['key' => $tag, 'label' => (string) __("trust::reviews.tags.{$tag}", [], $locale->value)], array_values(array_map('strval', (array) config('reviews.tags')))),
            'tags_max' => (int) config('reviews.tags_max'),
            'body_max' => (int) config('reviews.body_max'),
        ]]);
    }

    /**
     * Writes a review of the ad's seller. It shows at once, or waits for a person's check
     * (`status: held`).
     *
     * @throws ApiException as check
     * @throws ValidationException rating, tags, body (no phone numbers, emails or links)
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ad' => ['required', 'string', 'size:26'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            /** @var list<string> Words from the form's `tags`. */
            'tags' => ['sometimes', 'array', 'max:10'],
            'tags.*' => ['string', 'max:40'],
            'body' => ['nullable', 'string', 'max:5000'],
        ]);
        /** @var list<string> $tags */
        $tags = array_values(array_map('strval', (array) ($data['tags'] ?? [])));
        $review = $this->desk->write(self::member($request), (string) $data['ad'], (int) $data['rating'], $tags, isset($data['body']) ? (string) $data['body'] : null);

        return response()->json(['data' => $this->mine($review, Locale::current())], 201);
    }

    /** Deletes one of the member's own reviews. */
    public function destroy(Request $request, string $id): Response
    {
        $this->desk->delete(self::member($request), $id);

        return response()->noContent();
    }

    /** The published reviews of the member's own ads, the latest first, with their answers. */
    public function received(Request $request): JsonResponse
    {
        $page = (int) ($request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:500']])['page'] ?? 1);
        $list = Review::query()->where('seller_id', self::member($request))->where('status', Review::PUBLISHED)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(max(1, (int) config('reviews.per_page')), page: max(1, $page));
        /** @var list<Review> $reviews */
        $reviews = $list->items();
        $locale = Locale::current();

        return response()->json([
            /** @var list<array{id: string, rating: int, tags: list<array{key: string, label: string}>, body: string|null, text_lang: string|null, reviewer: array{name: string|null}, ad: array{id: string, title: string}|null, created_at: string|null, reply: array{body: string, text_lang: string|null, at: string|null}|null}> */
            'data' => array_map(fn (Review $review): array => $this->view->public($review, $locale), $reviews),
            'meta' => ['page' => (int) $list->currentPage(), 'last_page' => (int) $list->lastPage(), 'total' => (int) $list->total(), 'reply_max' => (int) config('reviews.reply_max')],
        ]);
    }

    /**
     * The seller's answer to a review of their ad; empty or null removes it.
     *
     * @throws ApiException not_found (404), review_not_published (409)
     * @throws ValidationException reply (no phone numbers, emails or links)
     */
    public function reply(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['reply' => ['present', 'nullable', 'string', 'max:5000']]);
        $review = $this->desk->reply(self::member($request), $id, isset($data['reply']) ? (string) $data['reply'] : null);

        return response()->json(['data' => $this->view->public($review, Locale::current())]);
    }

    /** Reports a published review to staff. Always 204: the member learns nothing more. */
    public function report(Request $request, string $id): Response
    {
        $this->desk->report(self::member($request), $id);

        return response()->noContent();
    }

    /**
     * @return array{id: string, rating: int, tags: list<array{key: string, label: string}>, body: string|null, text_lang: string|null, reviewer: array{name: string|null}, ad: array{id: string, title: string}|null, created_at: string|null, reply: array{body: string, text_lang: string|null, at: string|null}|null, status: 'published'|'held'|'hidden', rule: array{code: string, title: string}|null}
     */
    private function mine(Review $review, Locale $locale): array
    {
        $rule = $review->rule_code === null ? null : $this->rules->find($review->rule_code);

        return [
            ...$this->view->public($review, $locale),
            'status' => $review->status,
            'rule' => $rule === null ? null : ['code' => $rule->code, 'title' => $rule->title($locale)],
        ];
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
