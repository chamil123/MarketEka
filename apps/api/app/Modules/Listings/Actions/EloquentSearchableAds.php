<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\SearchableAd;
use App\Modules\Listings\Contracts\SearchableAds;
use App\Modules\Listings\Models\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class EloquentSearchableAds implements SearchableAds
{
    /** The columns search reads: nothing private (no private values, contact numbers or seller). */
    private const array COLUMNS = [
        'id', 'public_id', 'market_id', 'category_id', 'ad_type', 'title', 'description', 'text_script',
        'price_minor', 'currency', 'price_period', 'is_negotiable', 'condition', 'seller_kind',
        'province_id', 'district_id', 'city_id', 'lat', 'lng', 'attribute_values', 'published_at',
        'quality_score', 'cover_media_id', 'media_count', 'bumped_at', 'top_until', 'urgent_until', 'featured_until',
    ];

    public function among(array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        return self::toData(self::searchable()->whereIn('id', $listingIds)->get(self::COLUMNS));
    }

    public function each(int $marketId, int $chunk, callable $each): int
    {
        $total = 0;
        self::searchable()->where('market_id', $marketId)->select(self::COLUMNS)->chunkById($chunk, static function (Collection $ads) use ($each, &$total): void {
            $total += $ads->count();
            $each(self::toData($ads));
        });

        return $total;
    }

    public function count(int $marketId): int
    {
        return self::searchable()->where('market_id', $marketId)->count();
    }

    public function shown(string $publicId, bool $orGone = false): ?SearchableAd
    {
        $ad = Listing::query()->where('public_id', $publicId)->first([...self::COLUMNS, 'status', 'held_at', 'sold_at', 'expires_at', 'updated_at']);
        $visibility = $ad === null ? AdVisibility::Hidden : AdVisibility::of($ad);
        if ($ad === null || ! ($visibility->shown() || ($orGone && $visibility === AdVisibility::Gone))) {
            return null;
        }

        return self::toData(new Collection([$ad]))[0] ?? null;
    }

    /** @return Builder<Listing> */
    private static function searchable(): Builder
    {
        return Listing::query()->where('status', ListingStatus::Live->value)->whereNull('held_at');
    }

    /**
     * @param  Collection<int, Listing>  $ads
     * @return list<SearchableAd>
     */
    private static function toData(Collection $ads): array
    {
        return $ads->map(static fn (Listing $ad): SearchableAd => new SearchableAd(
            listingId: $ad->id,
            publicId: $ad->public_id,
            marketId: $ad->market_id,
            categoryId: $ad->category_id,
            adType: $ad->ad_type,
            title: $ad->title,
            description: $ad->description,
            textScript: $ad->text_script,
            priceMinor: $ad->price_minor,
            currency: $ad->currency,
            pricePeriod: $ad->price_period,
            negotiable: $ad->is_negotiable,
            condition: $ad->condition,
            sellerKind: $ad->seller_kind,
            provinceId: $ad->province_id === null ? null : (int) $ad->province_id,
            districtId: $ad->district_id === null ? null : (int) $ad->district_id,
            cityId: $ad->city_id === null ? null : (int) $ad->city_id,
            lat: $ad->getAttribute('lat') === null ? null : (float) $ad->getAttribute('lat'),
            lng: $ad->getAttribute('lng') === null ? null : (float) $ad->getAttribute('lng'),
            values: $ad->attribute_values,
            publishedAt: $ad->published_at,
            qualityScore: $ad->quality_score,
            coverMediaId: $ad->cover_media_id,
            mediaCount: $ad->media_count,
            bumpedAt: $ad->bumped_at,
            topUntil: $ad->top_until,
            urgentUntil: $ad->urgent_until,
            featuredUntil: $ad->featured_until,
        ))->values()->all();
    }
}
