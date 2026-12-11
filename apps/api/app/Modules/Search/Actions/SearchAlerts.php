<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchSort;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Events\SavedSearchMatched;
use App\Modules\Search\Models\SavedSearch;
use App\Modules\Search\Models\SearchAlertDelivery;
use App\Shared\Http\ApiException;

/**
 * The daily digest of saved searches (K-4-12, SRC-07; 09 §8 "one digest a day, not one message
 * per ad"). Each saved search with its alert on is run as its results page would run it, for the
 * ads that came on the site since its last digest (or since it was saved). When there are any,
 * the member is told once, with how many and the search's page; the ads named are recorded.
 *
 * Matching when the digest runs, rather than when each ad is approved (10 §7), keeps one search:
 * the same words, synonyms, spellings and filters as the page, so an alert never finds an ad the
 * page would not [A]. Once a day, whatever the hour it runs: a search told in the last
 * `search.saved.alert_hours` hours is left for the next run.
 */
final readonly class SearchAlerts
{
    public function __construct(
        private SearchAddress $addresses,
        private ListingSearch $search,
        private SavedSearches $saved,
        private Members $members,
    ) {}

    /** Sends the digests that are due; returns how many were sent. */
    public function run(): int
    {
        $sent = 0;
        $due = now()->subHours(max(1, (int) config('search.saved.alert_hours')));
        $searches = SavedSearch::query()->where('alerts', SavedSearch::DAILY)
            ->where(static fn ($query) => $query->whereNull('last_notified_at')->orWhere('last_notified_at', '<=', $due));

        foreach ($searches->lazyById(200) as $search) {
            try {
                $sent += $this->digest($search) ? 1 : 0;
            } catch (SearchUnavailable $e) {
                // Neither the engine nor the database answered: tomorrow's run covers these days too.
                report($e);

                return $sent;
            }
        }

        return $sent;
    }

    /** @throws SearchUnavailable */
    private function digest(SavedSearch $search): bool
    {
        $member = $this->members->find($search->user_id);
        if ($member === null || ! $member->isActive()) {
            return false;
        }
        // Since the last digest (an ad of that very second was in it), or since it was saved.
        $from = $search->last_notified_at === null ? $search->created_at->getTimestamp() : $search->last_notified_at->getTimestamp() + 1;
        try {
            ['query' => $query] = $this->addresses->read($search->address, 1, max(1, (int) config('search.saved.alert_ads')), false, SearchSort::Newest, $from);
        } catch (ApiException) {
            // Its category or place has gone: nothing can match it any more.
            return false;
        }
        $result = $this->search->search($query);
        if ($result->total === 0) {
            return false;
        }

        SearchAlertDelivery::query()->create([
            'saved_search_id' => $search->id,
            'listing_ids' => $result->publicIds,
            'found' => $result->total,
            'channel' => 'notice',
            'sent_at' => now(),
        ]);
        $search->forceFill(['last_notified_at' => now(), 'last_matched_at' => now()])->save();
        event(new SavedSearchMatched($search->user_id, $search->public_id, $result->total, $this->saved->name($search, $member->locale), $search->path));

        return true;
    }
}
