<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Listings\Contracts\EndedAds;
use App\Modules\Search\Models\Favourite;
use App\Modules\Search\Models\RecentlyViewed;
use App\Modules\Search\Models\SavedSearch;
use App\Modules\Search\Models\SearchAlertDelivery;
use App\Modules\Search\Models\SearchQueryCount;
use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;

/**
 * Buyers' periods (K-4-19; 11 §6).
 *
 * - favourites_of_ended_ads: a saved ad that ended (sold, expired, removed or deleted), 90 days
 *   after it ended: long enough for "Sold" to show on the member's list, then it goes.
 * - alert_deliveries: which ads each search-alert digest named, 90 days.
 * - recently_viewed: an ad on a member's list, 90 days after they last opened it.
 * - query_counts: the daily counts of what was searched (no one's searches), 13 months.
 * - saved_searches: a saved search unused for 12 months: not opened from the member's list, not
 *   changed, and no alert sent for it [A: an alert the member gets is a use]. Its deliveries go too.
 */
final readonly class SearchRetention implements RetentionTask
{
    public function __construct(private EndedAds $ads) {}

    public function rules(): array
    {
        return [
            'favourites_of_ended_ads' => fn (): int => $this->forgetEndedFavourites(),
            'alert_deliveries' => static fn (): int => Retention::delete(SearchAlertDelivery::query()->where('sent_at', '<', Retention::before('alert_deliveries'))),
            'recently_viewed' => static fn (): int => Retention::delete(RecentlyViewed::query()->where('viewed_at', '<', Retention::before('recently_viewed'))),
            'query_counts' => static fn (): int => Retention::delete(SearchQueryCount::query()->where('day', '<', Retention::before('query_counts')->toDateString())),
            'saved_searches' => static fn (): int => self::forgetUnusedSearches(),
        ];
    }

    private static function forgetUnusedSearches(): int
    {
        $before = Retention::before('saved_searches');
        $unused = SavedSearch::query()
            ->where('updated_at', '<', $before)
            ->where(static fn ($q) => $q->whereNull('last_opened_at')->orWhere('last_opened_at', '<', $before))
            ->where(static fn ($q) => $q->whereNull('last_notified_at')->orWhere('last_notified_at', '<', $before));
        $removed = 0;
        (clone $unused)->select('id')->chunkById(500, static function ($searches) use (&$removed): void {
            $ids = $searches->pluck('id')->all();
            SearchAlertDelivery::query()->whereIn('saved_search_id', $ids)->delete();
            $removed += SavedSearch::query()->whereIn('id', $ids)->delete();
        });

        return $removed;
    }

    private function forgetEndedFavourites(): int
    {
        $before = Retention::before('favourites_of_ended_ads');
        $count = 0;
        $after = 0;
        while (true) {
            /** @var list<int> $ids */
            $ids = Favourite::query()->where('listing_id', '>', $after)->distinct()->orderBy('listing_id')->limit(500)->pluck('listing_id')->map(static fn (mixed $id): int => (int) $id)->all();
            if ($ids === []) {
                return $count;
            }
            $ended = $this->ads->endedBefore($ids, $before);
            if ($ended !== []) {
                $count += Favourite::query()->whereIn('listing_id', $ended)->delete();
            }
            $after = (int) end($ids);
        }
    }
}
