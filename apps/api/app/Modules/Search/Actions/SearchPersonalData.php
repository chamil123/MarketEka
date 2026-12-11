<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Search\Models\Favourite;
use App\Modules\Search\Models\RecentlyViewed;
use App\Modules\Search\Models\SavedSearch;
use App\Modules\Search\Models\SearchAlertDelivery;
use App\Shared\Privacy\PersonalData;

/**
 * A member's saved ads, saved searches with their alerts, and recently viewed ads (K-4-18;
 * 11 §6). They serve only the member, so they all go when the account closes: alerts stop at
 * once. Nothing is left to erase later. Saves already counted on ads' figures stay there, as
 * numbers (K-4-16).
 */
final readonly class SearchPersonalData implements PersonalData
{
    public function name(): string
    {
        return 'search';
    }

    public function export(int $memberId): array
    {
        return array_filter([
            'saved_ads' => Favourite::query()->where('user_id', $memberId)->orderByDesc('created_at')->get()->map(static fn (Favourite $saved): array => [
                'ad' => $saved->listing_public_id,
                'price_when_saved' => $saved->price_at_save_minor,
                'saved_at' => $saved->created_at?->toIso8601ZuluString(),
            ])->all(),
            'saved_searches' => SavedSearch::query()->where('user_id', $memberId)->orderBy('id')->get()->map(static fn (SavedSearch $search): array => [
                'id' => $search->public_id,
                'search' => $search->address,
                'page' => $search->path,
                'alerts' => $search->alerts,
                'last_alert_at' => $search->last_notified_at?->toIso8601ZuluString(),
                'saved_at' => $search->created_at->toIso8601ZuluString(),
            ])->all(),
            'recently_viewed' => RecentlyViewed::query()->where('user_id', $memberId)->orderByDesc('viewed_at')->get()->map(static fn (RecentlyViewed $view): array => [
                'ad' => $view->listing_public_id,
                'viewed_at' => $view->viewed_at->toIso8601ZuluString(),
            ])->all(),
        ], static fn (array $rows): bool => $rows !== []);
    }

    public function close(int $memberId): void
    {
        $this->erase($memberId);
    }

    public function erase(int $memberId): int
    {
        $searches = SavedSearch::query()->where('user_id', $memberId)->pluck('id');

        return SearchAlertDelivery::query()->whereIn('saved_search_id', $searches)->delete()
            + SavedSearch::query()->whereIn('id', $searches)->delete()
            + Favourite::query()->where('user_id', $memberId)->delete()
            + RecentlyViewed::query()->where('user_id', $memberId)->delete();
    }
}
