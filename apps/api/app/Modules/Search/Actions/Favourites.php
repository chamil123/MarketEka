<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Listings\Contracts\AdCard;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\AdStat;
use App\Modules\Listings\Contracts\AdStats;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Search\Models\Favourite;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;

/**
 * A member's saved ads (K-4-11, BUY-01): an ad on the site is saved with the heart on its card or
 * its page, at most `search.favourites.max` of them, and stays in their list whatever becomes of
 * it, so they can see it was sold.
 */
final class Favourites
{
    public function __construct(
        private readonly ListingStates $ads,
        private readonly AdCards $cards,
        private readonly AdStats $stats,
    ) {}

    /**
     * Saves an ad on the site; saving it again changes nothing.
     *
     * @throws ApiException not_found (404), favourites_full (409)
     */
    public function save(int $memberId, string $publicId): void
    {
        $ad = $this->ads->find($publicId);
        $card = $ad === null ? null : ($this->cards->of([$publicId], Locale::English)[$publicId] ?? null);
        if ($ad === null || ! $card instanceof AdCard) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        $saved = Favourite::query()->where('user_id', $memberId);
        if ((clone $saved)->where('listing_id', $ad->listingId)->exists()) {
            return;
        }
        $max = (int) config('search.favourites.max');
        if ((clone $saved)->count() >= $max) {
            throw new ApiException('favourites_full', 'search::errors.favourites_full', 409, params: ['max' => $max]);
        }

        $saved = Favourite::query()->insertOrIgnore([
            'user_id' => $memberId,
            'listing_id' => $ad->listingId,
            'listing_public_id' => $ad->publicId,
            'price_at_save_minor' => $card->priceMinor,
            'created_at' => now(),
        ]);
        if ($saved > 0) {
            // For the seller's figures (K-4-16).
            $this->stats->count($ad->listingId, AdStat::Save);
        }
    }

    /** Removes an ad from the member's list; one not in it changes nothing. */
    public function remove(int $memberId, string $publicId): void
    {
        $listingId = Favourite::query()->where('user_id', $memberId)->where('listing_public_id', $publicId)->value('listing_id');
        if ($listingId !== null && Favourite::query()->where('user_id', $memberId)->where('listing_id', $listingId)->delete() > 0) {
            // A save taken back, for the seller's figures (K-4-16).
            $this->stats->count((int) $listingId, AdStat::Save, -1);
        }
    }

    /**
     * The public ids of every ad the member saved, the newest first.
     *
     * @return list<string>
     */
    public function ids(int $memberId): array
    {
        return array_values(array_map('strval', Favourite::query()->where('user_id', $memberId)->orderByDesc('created_at')->orderByDesc('listing_id')->pluck('listing_public_id')->all()));
    }

    /**
     * One page of the member's saved ads, the newest saved first, as cards that say what each ad
     * is now (`shown`, `available`); an ad deleted for good has no card and is left out.
     *
     * `known`: by public id, the lowest price the member knows of each (when they saved it, or
     * their last price alert, K-5-16), so the list can say what a cheaper ad cost before.
     *
     * @return array{cards: list<AdCard>, total: int, known: array<string, int|null>}
     */
    public function page(int $memberId, int $page, int $perPage, Locale $locale): array
    {
        $saved = Favourite::query()->where('user_id', $memberId);
        $total = (clone $saved)->count();
        $rows = $saved->orderByDesc('created_at')->orderByDesc('listing_id')->forPage(max(1, $page), max(1, $perPage))->get();
        $ids = array_values(array_map('intval', $rows->pluck('listing_id')->all()));
        $cards = $this->cards->ofListings($ids, $locale);
        $known = [];
        foreach ($rows as $row) {
            $known[$row->listing_public_id] = $row->price_at_save_minor;
        }

        return ['cards' => array_values(array_filter(array_map(static fn (int $id): ?AdCard => $cards[$id] ?? null, $ids))), 'total' => $total, 'known' => $known];
    }
}
