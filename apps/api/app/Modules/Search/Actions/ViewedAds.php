<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Search\Models\RecentlyViewed;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Retention\Retention;
use Carbon\CarbonImmutable;

/**
 * The ads a member opened lately (K-4-15, SRC-10; 05 §B "local storage for guests, server for
 * members"): the newest first, an ad once, at most `search.recently_viewed.max`, each kept
 * for the period `recently_viewed` (config/retention.php). Only ads whose page can be opened
 * (live, or sold or ended lately) are kept and listed; a member's own ads are not [A]. A guest's list stays on their
 * device: its cards are read here by public id, and it joins the member's list when they sign in.
 */
final readonly class ViewedAds
{
    public function __construct(
        private ListingStates $ads,
        private AdCards $cards,
    ) {}

    /**
     * Records that the member opened an ad now: it goes to the top of their list.
     *
     * @throws ApiException not_found (404): its page cannot be opened
     */
    public function record(int $memberId, string $publicId): void
    {
        $ad = $this->ads->find($publicId);
        if ($ad === null || ! $this->shown([$publicId])) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if ($ad->sellerId !== $memberId) {
            $this->put($memberId, [$ad->listingId => [$ad->publicId, CarbonImmutable::now()]]);
        }
    }

    /**
     * Adds the ads the member viewed on this device before signing in, each at the time it was
     * viewed. A time to come counts as now; one older than the days kept, an ad whose page cannot
     * be opened, and the member's own are left out. An ad already in the list keeps the later time.
     *
     * @param  list<array{id: string, viewed_at: CarbonImmutable}>  $views
     */
    public function merge(int $memberId, array $views): void
    {
        $now = CarbonImmutable::now();
        $oldest = $now->subDays(self::days());
        /** @var array<string, CarbonImmutable> $latest */
        $latest = [];
        foreach ($views as ['id' => $id, 'viewed_at' => $at]) {
            $at = $at->greaterThan($now) ? $now : $at;
            if ($at->lessThan($oldest) || (isset($latest[$id]) && $latest[$id]->greaterThanOrEqualTo($at))) {
                continue;
            }
            $latest[$id] = $at;
        }
        $shown = $this->shownOf(array_keys($latest));

        $rows = [];
        foreach ($latest as $id => $at) {
            $ad = in_array($id, $shown, true) ? $this->ads->find($id) : null;
            if ($ad !== null && $ad->sellerId !== $memberId) {
                $rows[$ad->listingId] = [$ad->publicId, $at];
            }
        }
        $this->put($memberId, $rows);
    }

    /** Empties the member's list. */
    public function clear(int $memberId): void
    {
        RecentlyViewed::query()->where('user_id', $memberId)->delete();
    }

    /** Takes one ad off the member's list; nothing happens if it is not there. */
    public function forget(int $memberId, string $publicId): void
    {
        RecentlyViewed::query()->where('user_id', $memberId)->where('listing_public_id', $publicId)->delete();
    }

    /**
     * The member's list, the latest viewed first, as cards that say what each ad is now; an ad
     * whose page can no longer be opened is left out.
     *
     * @return list<ViewedAd>
     */
    public function list(int $memberId, Locale $locale): array
    {
        $rows = RecentlyViewed::query()->where('user_id', $memberId)->where('viewed_at', '>=', CarbonImmutable::now()->subDays(self::days()))
            ->orderByDesc('viewed_at')->orderByDesc('listing_id')->limit(self::max())->get(['listing_id', 'viewed_at']);
        $cards = $this->cards->ofListings(array_values(array_map('intval', $rows->pluck('listing_id')->all())), $locale);

        $list = [];
        foreach ($rows as $row) {
            $card = $cards[$row->listing_id] ?? null;
            if ($card !== null && $card->shown) {
                $list[] = new ViewedAd($card, $row->viewed_at);
            }
        }

        return $list;
    }

    /**
     * The cards of the ads a guest viewed, kept on their device, in the order given; an ad whose
     * page can no longer be opened is left out.
     *
     * @param  list<string>  $publicIds
     * @return list<ViewedAd>
     */
    public function cardsOf(array $publicIds, Locale $locale): array
    {
        $cards = $this->cards->ofAds(array_slice(array_values(array_unique($publicIds)), 0, self::max()), $locale);

        $list = [];
        foreach (array_values(array_unique($publicIds)) as $id) {
            $card = $cards[$id] ?? null;
            if ($card !== null && $card->shown) {
                $list[] = new ViewedAd($card);
            }
        }

        return $list;
    }

    public static function max(): int
    {
        return max(1, (int) config('search.recently_viewed.max'));
    }

    public static function days(): int
    {
        return Retention::days('recently_viewed');
    }

    /** @param list<string> $publicIds */
    private function shown(array $publicIds): bool
    {
        return $this->shownOf($publicIds) !== [];
    }

    /**
     * @param  list<string>  $publicIds
     * @return list<string> those whose page can be opened
     */
    private function shownOf(array $publicIds): array
    {
        $shown = [];
        foreach ($this->cards->ofAds($publicIds, Locale::English) as $id => $card) {
            if ($card->shown) {
                $shown[] = (string) $id;
            }
        }

        return $shown;
    }

    /**
     * Writes the views, keeping the later time of an ad already listed, then lets the oldest go
     * past the most kept.
     *
     * @param  array<int, array{0: string, 1: CarbonImmutable}>  $rows  by listing id
     */
    private function put(int $memberId, array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $before = RecentlyViewed::query()->where('user_id', $memberId)->whereIn('listing_id', array_keys($rows))->get(['listing_id', 'viewed_at'])->keyBy('listing_id');

        $values = [];
        foreach ($rows as $listingId => [$publicId, $at]) {
            $earlier = $before->get($listingId)?->viewed_at;
            $values[] = [
                'user_id' => $memberId,
                'listing_id' => $listingId,
                'listing_public_id' => $publicId,
                'viewed_at' => $earlier !== null && $earlier->greaterThan($at) ? $earlier : $at,
            ];
        }
        RecentlyViewed::query()->upsert($values, ['user_id', 'listing_id'], ['viewed_at']);

        $over = RecentlyViewed::query()->where('user_id', $memberId)->orderByDesc('viewed_at')->orderByDesc('listing_id')
            ->offset(self::max())->limit(1_000)->pluck('listing_id')->all();
        if ($over !== []) {
            RecentlyViewed::query()->where('user_id', $memberId)->whereIn('listing_id', $over)->delete();
        }
    }
}
