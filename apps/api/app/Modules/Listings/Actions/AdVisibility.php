<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;

/**
 * What the public may see of an ad (12 §3.6):
 *
 *   public   live: the whole page, indexed;
 *   ended    sold or expired in the last 30 days: the page stays, "no longer available", not indexed;
 *   gone     sold or expired longer ago, or removed for breaking the rules: 410;
 *   hidden   not on the site (a draft, in review, returned, paused), or held while its seller's
 *            account is suspended or banned (K-2-21): 404, as if it did not exist.
 */
enum AdVisibility: string
{
    case Public = 'public';
    case Ended = 'ended';
    case Gone = 'gone';
    case Hidden = 'hidden';

    /** Days a sold or expired ad's page stays (12 §3.6). */
    public const int ENDED_DAYS = 30;

    public static function of(Listing $listing): self
    {
        if ($listing->held_at !== null) {
            return self::Hidden;
        }

        return match ($listing->status) {
            ListingStatus::Live => self::Public,
            ListingStatus::Sold, ListingStatus::Expired => ($listing->sold_at ?? $listing->expires_at ?? $listing->updated_at)?->greaterThan(now()->subDays(self::ENDED_DAYS)) ? self::Ended : self::Gone,
            ListingStatus::Removed => self::Gone,
            default => self::Hidden,
        };
    }

    /** Its page and photos may be shown. */
    public function shown(): bool
    {
        return $this === self::Public || $this === self::Ended;
    }
}
