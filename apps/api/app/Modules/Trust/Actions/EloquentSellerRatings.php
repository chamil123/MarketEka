<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Trust\Models\Review;
use App\Shared\Reviews\RatingSummary;
use App\Shared\Reviews\SellerRatings;

/**
 * Sellers' ratings from their published reviews (K-5-09): the count, and the average to one
 * decimal once there are `reviews.min_shown`.
 */
final class EloquentSellerRatings implements SellerRatings
{
    public function of(int $sellerId): RatingSummary
    {
        return $this->ofMany([$sellerId])[$sellerId];
    }

    public function ofMany(array $sellerIds, bool $together = false): array
    {
        $ids = array_values(array_unique($sellerIds));
        $query = Review::query()->where('status', Review::PUBLISHED)->whereIn('seller_id', $ids ?: [0]);
        if ($together) {
            $row = $query->selectRaw('count(*) as reviews, sum(rating) as stars')->first();

            return [0 => self::summary((int) ($row?->getAttribute('reviews') ?? 0), (int) ($row?->getAttribute('stars') ?? 0))];
        }

        $rows = $query->groupBy('seller_id')->selectRaw('seller_id, count(*) as reviews, sum(rating) as stars')->get()->keyBy('seller_id');
        $summaries = [];
        foreach ($ids as $id) {
            $row = $rows->get($id);
            $summaries[$id] = self::summary((int) ($row?->getAttribute('reviews') ?? 0), (int) ($row?->getAttribute('stars') ?? 0));
        }

        return $summaries;
    }

    private static function summary(int $count, int $stars): RatingSummary
    {
        $shown = $count > 0 && $count >= max(1, (int) config('reviews.min_shown'));

        return new RatingSummary($count, $shown ? round($stars / $count, 1) : null);
    }
}
