<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\I18n\Text;
use App\Shared\Media\PerceptualHash;

/**
 * The same-account duplicate check (K-2-16, FR-L7, LST-09): an ad identical or nearly identical
 * to another of the member's ads still on the site, or on its way there, is refused with an
 * explanation. "The same ad" is:
 *
 *   - one of its photos is one of the other ad's photos (perceptual hash, PerceptualHash::SAME_PHOTO
 *     bits apart or fewer; plain photos are not compared), or
 *   - the same title once normalised, in the same category, at the same price.
 *
 * A dealer's three Toyota Axios with the same title but their own photos and prices pass. Across
 * accounts the photos are checked by the risk rules later (R3), not refused here.
 */
final class DuplicateAds
{
    /** Ads compared: the member's most recent ones. */
    private const int RECENT = 500;

    /** Statuses of ads that count: on the site, waiting for review, paused, or returned to fix. */
    private const array ACTIVE = [ListingStatus::Live, ListingStatus::PendingReview, ListingStatus::Paused, ListingStatus::Returned];

    /**
     * The hash of a title in a category (listings.content_hash): lower case, letters and digits
     * only, in any script, so "Toyota Axio 2017!" and "toyota  axio 2017" are the same.
     */
    public static function titleHash(int $categoryId, string $title): string
    {
        $plain = (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtolower(Text::normalize($title, singleLine: true)));

        return hash('sha256', $categoryId.'|'.$plain);
    }

    /**
     * The member's other ad that this one repeats, if any. A change to an ad (K-2-14) is not
     * compared with that ad itself.
     *
     * @param  list<string>  $photoHashes
     */
    public function find(int $userId, int $categoryId, string $titleHash, ?int $priceMinor, array $photoHashes, ?int $exceptListingId = null): ?Listing
    {
        $active = array_map(static fn (ListingStatus $status): string => $status->value, self::ACTIVE);

        $sameText = Listing::query()->where('user_id', $userId)->whereIn('status', $active)
            ->where('category_id', $categoryId)->where('content_hash', $titleHash)
            ->where(static fn ($query) => $priceMinor === null ? $query->whereNull('price_minor') : $query->where('price_minor', $priceMinor))
            ->when($exceptListingId !== null, static fn ($query) => $query->whereKeyNot($exceptListingId))
            ->first();
        if ($sameText !== null) {
            return $sameText;
        }

        $hashes = array_values(array_filter($photoHashes, PerceptualHash::informative(...)));
        if ($hashes === []) {
            return null;
        }
        $recent = Listing::query()->where('user_id', $userId)->whereIn('status', $active)
            ->when($exceptListingId !== null, static fn ($query) => $query->whereKeyNot($exceptListingId))
            ->orderByDesc('id')->limit(self::RECENT)->pluck('id')->all();
        $photos = ListingMedia::query()->whereIn('listing_id', $recent)->where('status', PhotoStatus::Ready->value)->whereNotNull('phash')->get(['listing_id', 'phash']);

        foreach ($photos as $photo) {
            if (! PerceptualHash::informative((string) $photo->phash)) {
                continue;
            }
            foreach ($hashes as $hash) {
                if (PerceptualHash::distance($hash, (string) $photo->phash) <= PerceptualHash::SAME_PHOTO) {
                    return Listing::query()->find($photo->listing_id);
                }
            }
        }

        return null;
    }
}
