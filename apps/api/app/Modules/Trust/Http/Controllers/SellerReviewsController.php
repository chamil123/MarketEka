<?php

declare(strict_types=1);

namespace App\Modules\Trust\Http\Controllers;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Trust\Http\Resources\ReviewView;
use App\Modules\Trust\Models\Review;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Reviews\SellerRatings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A seller's published reviews (K-5-09, TRS-06), for their profile: the summary (how many, the
 * average once there are enough, and how many of each rating), then the reviews, the latest
 * first, with the seller's answers. Public, while reviews are on.
 */
final readonly class SellerReviewsController
{
    public function __construct(
        private Members $members,
        private SellerRatings $ratings,
        private ReviewView $view,
    ) {}

    /**
     * @throws ApiException not_found (404): no such member, or not active
     */
    public function __invoke(Request $request, string $id): JsonResponse
    {
        $page = (int) ($request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:500']])['page'] ?? 1);
        $seller = $this->members->findByPublicId($id);
        if ($seller === null || $seller->status !== MemberStatus::Active) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        $locale = Locale::current();
        $stars = Review::query()->where('seller_id', $seller->id)->where('status', Review::PUBLISHED)
            ->groupBy('rating')->selectRaw('rating, count(*) as reviews')->pluck('reviews', 'rating')->all();
        $list = Review::query()->where('seller_id', $seller->id)->where('status', Review::PUBLISHED)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(max(1, (int) config('reviews.per_page')), page: max(1, $page));
        /** @var list<Review> $reviews */
        $reviews = $list->items();

        return response()->json([
            /** @var list<array{id: string, rating: int, tags: list<array{key: string, label: string}>, body: string|null, text_lang: string|null, reviewer: array{name: string|null}, ad: array{id: string, title: string}|null, created_at: string|null, reply: array{body: string, text_lang: string|null, at: string|null}|null}> */
            'data' => array_map(fn (Review $review): array => $this->view->public($review, $locale), $reviews),
            'meta' => [
                /** @var array{count: int, average: float|null} `average` to one decimal, once there are enough reviews. */
                'summary' => $this->ratings->of($seller->id)->toArray(),
                /** @var list<array{rating: int, reviews: int}> How many reviews gave each rating, from 5 down to 1. */
                'stars' => array_map(static fn (int $rating): array => ['rating' => $rating, 'reviews' => (int) ($stars[$rating] ?? 0)], [5, 4, 3, 2, 1]),
                'page' => (int) $list->currentPage(),
                'last_page' => (int) $list->lastPage(),
                /** @var int Reviews before an average is shown. */
                'min_shown' => max(1, (int) config('reviews.min_shown')),
            ],
        ]);
    }
}
