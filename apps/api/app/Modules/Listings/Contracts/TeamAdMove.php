<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * What a business's team may do to many of its ads at once (K-5-05; 09 §5.10): the seller's own
 * moves (K-2-14), never a change of what the ad says, and never deleting it.
 */
enum TeamAdMove: string
{
    /** Takes a live ad off the site for now; it keeps its end date. */
    case Pause = 'pause';
    /** Puts a paused ad back on the site, until its end date. */
    case Resume = 'resume';
    /** Marks a live or paused ad sold (final). */
    case Sold = 'sold';
    /** Runs an ended ad again, free (BR3). */
    case Renew = 'renew';

    /** The status the ad moves to. */
    public function target(): ListingStatus
    {
        return match ($this) {
            self::Pause => ListingStatus::Paused,
            self::Resume, self::Renew => ListingStatus::Live,
            self::Sold => ListingStatus::Sold,
        };
    }

    /**
     * The statuses an ad may have for this move.
     *
     * @return list<ListingStatus>
     */
    public function startsFrom(): array
    {
        return match ($this) {
            self::Pause => [ListingStatus::Live],
            self::Resume => [ListingStatus::Paused],
            self::Sold => [ListingStatus::Live, ListingStatus::Paused],
            self::Renew => [ListingStatus::Expired],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $move): string => $move->value, self::cases());
    }
}
