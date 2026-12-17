<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\AdCard;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Search\Events\SavedAdPriceDropped;
use App\Modules\Search\Models\Favourite;
use App\Shared\I18n\Locale;

/**
 * Price-drop alerts on saved ads (K-5-16, BUY-03). When an ad on the site changes, each member
 * who saved it is told once if its price is now lower than the lowest they know: the price when
 * they saved it, or the one of their last alert. So a price put up and then back down is no
 * "drop" [A], and nobody is told of the same price twice.
 *
 * Bounds, from `search.favourites.price_alerts`: `on`; a drop smaller than `min_percent` of the
 * known price is not worth a notice; one alert per saved ad in `every_hours` hours [A] (a second
 * drop inside that time is told with the ad's next change, or seen in the list). The seller's own
 * saved copy, and a member whose account is not active, get none. Which channels carry it is the
 * member's choice for "Alerts" (K-4-14).
 */
final readonly class PriceDropAlerts
{
    public function __construct(
        private AdCards $cards,
        private Members $members,
    ) {}

    /** Tells the members who saved this ad of a lower price; returns how many were told. */
    public function check(int $listingId, int $sellerId): int
    {
        if (config('search.favourites.price_alerts.on') !== true) {
            return 0;
        }
        $card = $this->cards->ofListings([$listingId], Locale::English)[$listingId] ?? null;
        if (! $card instanceof AdCard || ! $card->available || $card->priceMinor === null || $card->priceMinor <= 0) {
            return 0;
        }
        $price = $card->priceMinor;
        $percent = max(0, (int) config('search.favourites.price_alerts.min_percent'));
        $quiet = now()->subHours(max(0, (int) config('search.favourites.price_alerts.every_hours')));

        $told = 0;
        $waiting = Favourite::query()->where('listing_id', $listingId)->where('user_id', '!=', $sellerId)
            ->whereRaw('COALESCE(price_alerted_minor, price_at_save_minor) > ?', [$price])
            ->where(static fn ($query) => $query->whereNull('price_alerted_at')->orWhere('price_alerted_at', '<=', $quiet))
            ->orderBy('user_id');

        foreach ($waiting->lazy(500) as $saved) {
            $known = (int) ($saved->price_alerted_minor ?? $saved->price_at_save_minor);
            if (($known - $price) * 100 < $known * $percent || $this->members->find($saved->user_id)?->isActive() !== true) {
                continue;
            }
            // Only one worker tells of this price: the row is taken with its old value.
            $taken = Favourite::query()->where('user_id', $saved->user_id)->where('listing_id', $listingId)
                ->whereRaw('COALESCE(price_alerted_minor, price_at_save_minor) = ?', [$known])
                ->update(['price_alerted_minor' => $price, 'price_alerted_at' => now()]);
            if ($taken === 1) {
                event(new SavedAdPriceDropped($saved->user_id, $card->publicId, $card->title, $price, $known, $card->currency));
                $told++;
            }
        }

        return $told;
    }
}
