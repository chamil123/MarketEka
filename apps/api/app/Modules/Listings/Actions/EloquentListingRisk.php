<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingRisk;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Contracts\ReusedPhotos;
use App\Modules\Listings\Contracts\ReviewQueue;
use App\Modules\Listings\Contracts\SubmittedAd;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\Audit\ActorType;
use App\Shared\Media\PerceptualHash;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The seller's history counts deleted ads too: deleting an ad does not undo what it was.
 */
final class EloquentListingRisk implements ListingRisk
{
    /** Ads named as examples of where a photo was found. */
    private const int EXAMPLES = 3;

    /** Ads read in one query when the ads a photo was found on are looked up. */
    private const int LOOKUP = 500;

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

    public function photosOnOtherAccounts(int $listingId, int $sellerId, CarbonImmutable $since, int $limit): ?ReusedPhotos
    {
        $own = [];
        foreach (self::readyPhotos()->where('listing_id', $listingId)->pluck('phash') as $hash) {
            $halves = PerceptualHash::informative((string) $hash) ? PerceptualHash::halves((string) $hash) : null;
            if ($halves !== null) {
                $own[(string) $hash] = $halves;
            }
        }
        if ($own === []) {
            return null;
        }

        $others = self::readyPhotos()->where('user_id', '!=', $sellerId)->whereNotNull('listing_id')->where('created_at', '>=', $since);
        // Read in PHP, so that it works the same on every database: a photo is "the same" up to a
        // few bits apart, which no index answers. The exact copies come first, by the index, so
        // the limit never hides them.
        $limit = max(0, $limit);
        $sources = [
            (clone $others)->whereIn('phash', array_map(strval(...), array_keys($own)))->limit($limit)->toBase()->select(['listing_id', 'phash'])->cursor(),
            (clone $others)->orderByDesc('id')->limit($limit)->toBase()->select(['listing_id', 'phash'])->cursor(),
        ];

        $photos = [];
        $ads = [];
        foreach ($sources as $rows) {
            foreach ($rows as $row) {
                $theirs = PerceptualHash::halves((string) $row->phash);
                if ($theirs === null) {
                    continue;
                }
                foreach ($own as $hash => $mine) {
                    if (PerceptualHash::apart($mine, $theirs) <= PerceptualHash::SAME_PHOTO) {
                        $photos[$hash] = true;
                        $ads[(int) $row->listing_id] = true;
                    }
                }
            }
        }

        return $ads === [] ? null : self::reused(count($photos), array_keys($ads));
    }

    /**
     * What was found, from the ads the photos are on: the newest first. A deleted ad (by its
     * seller, or with their account) still counts, but staff cannot open it, so it is never one
     * of the examples.
     *
     * @param  list<int>  $adIds
     */
    private static function reused(int $photos, array $adIds): ReusedPhotos
    {
        // Looked up in parts: a stock photo can be on more ads than one query takes as a list.
        $found = [];
        foreach (array_chunk($adIds, self::LOOKUP) as $ids) {
            foreach (Listing::withTrashed()->whereKey($ids)->get(['id', 'public_id', 'user_id', 'status', 'deleted_at']) as $ad) {
                $found[] = $ad;
            }
        }
        usort($found, static fn (Listing $a, Listing $b): int => $b->id <=> $a->id);
        $removed = static fn (Listing $ad): bool => $ad->status === ListingStatus::Removed;
        $open = array_values(array_filter($found, static fn (Listing $ad): bool => ! $ad->trashed()));
        $examples = [...array_filter($open, $removed), ...array_filter($open, static fn (Listing $ad): bool => ! $removed($ad))];

        return new ReusedPhotos(
            photos: $photos,
            ads: count($found),
            accounts: count(array_unique(array_map(static fn (Listing $ad): int => $ad->user_id, $found))),
            removed: count(array_filter($found, $removed)),
            examples: array_map(static fn (Listing $ad): string => $ad->public_id, array_slice($examples, 0, self::EXAMPLES)),
        );
    }

    public function publishedCount(int $sellerId): int
    {
        return Listing::withTrashed()->where('user_id', $sellerId)->whereNotNull('published_at')->count();
    }

    public function sentSince(int $sellerId, CarbonImmutable $since, int $limit): array
    {
        return array_map(intval(...), ListingStatusChange::query()
            ->whereIn('listing_id', self::adsOf($sellerId))
            ->where('to_status', ListingStatus::PendingReview->value)
            ->where('created_at', '>=', $since)
            ->orderByDesc('listing_id')->distinct()->limit(max(0, $limit))
            ->pluck('listing_id')->all());
    }

    public function rank(int $listingId, int $score, ReviewQueue $queue): void
    {
        Listing::query()->whereKey($listingId)->where('status', ListingStatus::PendingReview->value)
            ->update(['risk_score' => max(0, min(100, $score)), 'review_queue' => $queue->value]);
    }

    /** @return Builder<ListingMedia> */
    private static function readyPhotos(): Builder
    {
        return ListingMedia::query()->where('status', PhotoStatus::Ready->value)->whereNotNull('phash');
    }

    /** @return Builder<Listing> */
    private static function adsOf(int $sellerId): Builder
    {
        return Listing::withTrashed()->select('id')->where('user_id', $sellerId);
    }
}
