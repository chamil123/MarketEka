<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\AdPlacement;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Modules\Listings\Contracts\PromotableAd;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Models\Listing;
use Carbon\CarbonImmutable;

/**
 * Paid placements kept on the ad (K-6-01). The columns are written without touching `updated_at`:
 * a boost is not an edit, and the ad page's "updated" date stays the seller's.
 */
final class EloquentAdPlacements implements AdPlacements
{
    public function find(string $publicId): ?PromotableAd
    {
        $listing = Listing::query()->where('public_id', $publicId)->first();

        return $listing === null ? null : self::data($listing);
    }

    public function findById(int $listingId): ?PromotableAd
    {
        $listing = Listing::query()->find($listingId);

        return $listing === null ? null : self::data($listing);
    }

    public function bump(int $listingId): void
    {
        $this->write($listingId, ['bumped_at' => CarbonImmutable::now()]);
    }

    public function place(int $listingId, AdPlacement $placement, CarbonImmutable $until): void
    {
        if (! $placement->lasts()) {
            $this->bump($listingId);

            return;
        }
        $listing = Listing::query()->find($listingId);
        $current = $listing === null ? null : self::data($listing)->until($placement, CarbonImmutable::now());
        if ($listing === null || ($current !== null && ! $until->isAfter($current))) {
            return;
        }
        $this->write($listingId, [self::column($placement) => $until]);
    }

    public function withdraw(int $listingId, AdPlacement $placement): void
    {
        if ($placement->lasts()) {
            $this->write($listingId, [self::column($placement) => null]);
        }
    }

    /**
     * @param  array<string, CarbonImmutable|null>  $values
     */
    private function write(int $listingId, array $values): void
    {
        $listing = Listing::query()->find($listingId);
        if ($listing === null) {
            return;
        }
        Listing::query()->whereKey($listingId)->toBase()->update($values);
        event(new ListingUpdated($listing->id, $listing->public_id, $listing->user_id));
    }

    private static function column(AdPlacement $placement): string
    {
        return match ($placement) {
            AdPlacement::Top => 'top_until',
            AdPlacement::Urgent => 'urgent_until',
            AdPlacement::Featured => 'featured_until',
            AdPlacement::Bump => 'bumped_at',
        };
    }

    private static function data(Listing $listing): PromotableAd
    {
        return new PromotableAd(
            listingId: $listing->id,
            publicId: $listing->public_id,
            sellerId: $listing->user_id,
            status: $listing->status,
            title: $listing->title,
            categoryId: $listing->category_id,
            districtId: $listing->district_id,
            bumpedAt: $listing->bumped_at,
            topUntil: $listing->top_until,
            urgentUntil: $listing->urgent_until,
            featuredUntil: $listing->featured_until,
        );
    }
}
