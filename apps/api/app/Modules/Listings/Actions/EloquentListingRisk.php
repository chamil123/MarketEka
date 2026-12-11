<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingRisk;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\ReviewQueue;
use App\Modules\Listings\Contracts\SubmittedAd;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\Audit\ActorType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The seller's history counts deleted ads too: deleting an ad does not undo what it was.
 */
final class EloquentListingRisk implements ListingRisk
{
    public function submitted(int $listingId): ?SubmittedAd
    {
        $listing = Listing::query()->whereKey($listingId)->where('status', ListingStatus::PendingReview->value)->first();
        if ($listing === null) {
            return null;
        }
        $sent = ListingStatusChange::query()->where('listing_id', $listing->id)
            ->where('to_status', ListingStatus::PendingReview->value)->orderByDesc('id')->first();

        return new SubmittedAd(
            listingId: $listing->id,
            publicId: $listing->public_id,
            sellerId: $listing->user_id,
            sellerKind: $listing->seller_kind,
            categoryId: $listing->category_id,
            adType: $listing->ad_type,
            title: $listing->title,
            description: $listing->description,
            priceMinor: $listing->price_minor,
            currency: $listing->currency,
            sentAt: $sent->created_at ?? now()->toImmutable(),
            isNew: $sent === null || $sent->from_status === ListingStatus::Draft,
            ranked: $listing->review_queue !== null,
            queue: $listing->review_queue,
        );
    }

    public function newAdsSince(int $sellerId, CarbonImmutable $since): int
    {
        return ListingStatusChange::query()
            ->whereIn('listing_id', self::adsOf($sellerId))
            ->where('from_status', ListingStatus::Draft->value)
            ->where('to_status', ListingStatus::PendingReview->value)
            ->where('created_at', '>=', $since)
            ->count();
    }

    public function publishedBefore(int $sellerId, int $exceptListingId): bool
    {
        return Listing::withTrashed()->where('user_id', $sellerId)->whereKeyNot($exceptListingId)->whereNotNull('published_at')->exists();
    }

    public function removedSince(int $sellerId, CarbonImmutable $since, int $exceptListingId): int
    {
        return ListingStatusChange::query()
            ->whereIn('listing_id', self::adsOf($sellerId)->whereKeyNot($exceptListingId))
            ->where('to_status', ListingStatus::Removed->value)
            ->where('actor_type', ActorType::Staff->value)
            ->where('created_at', '>=', $since)
            ->distinct()
            ->count('listing_id');
    }

    public function rank(int $listingId, int $score, ReviewQueue $queue): void
    {
        Listing::query()->whereKey($listingId)->where('status', ListingStatus::PendingReview->value)
            ->update(['risk_score' => max(0, min(100, $score)), 'review_queue' => $queue->value]);
    }

    /** @return Builder<Listing> */
    private static function adsOf(int $sellerId): Builder
    {
        return Listing::withTrashed()->select('id')->where('user_id', $sellerId);
    }
}
