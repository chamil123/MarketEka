<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions\Stats;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Listings\Models\ListingDailyStat;
use App\Modules\Listings\Models\ListingMonthlyStat;
use Carbon\CarbonImmutable;

/**
 * An ad's figures as its seller sees them (K-4-16, 09 §5.9): the totals since it was posted, and
 * its views on each of the last `listings.stats.days_shown` days, the oldest first. Read for a
 * page of ads at once (`preload`), once a request.
 *
 * @phpstan-type Figures array{views: int, reveals: int, whatsapp: int, chats: int, saves: int, days: list<array{date: string, views: int}>}
 */
final class ListingStatistics
{
    /** @var array<int, Figures> */
    private array $loaded = [];

    public function __construct(private readonly Markets $markets) {}

    /** @param list<int> $listingIds */
    public function preload(array $listingIds): void
    {
        $ids = array_values(array_diff(array_unique($listingIds), array_keys($this->loaded)));
        if ($ids === []) {
            return;
        }
        $today = CarbonImmutable::now($this->markets->default()->timezone)->startOfDay();
        $shown = max(1, (int) config('listings.stats.days_shown'));
        /** @var list<string> $dates */
        $dates = [];
        for ($i = $shown - 1; $i >= 0; $i--) {
            $dates[] = $today->subDays($i)->toDateString();
        }

        $totals = ListingDailyStat::query()->whereIn('listing_id', $ids)->groupBy('listing_id')
            ->selectRaw('listing_id, sum(views) as views, sum(reveals) as reveals, sum(whatsapp_clicks) as whatsapp, sum(chats) as chats, sum(favourites) as saves')
            ->get()->keyBy('listing_id');
        // Daily rows older than 24 months are rolled up to months (K-4-19): the totals add both.
        $months = ListingMonthlyStat::query()->whereIn('listing_id', $ids)->groupBy('listing_id')
            ->selectRaw('listing_id, sum(views) as views, sum(reveals) as reveals, sum(whatsapp_clicks) as whatsapp, sum(chats) as chats, sum(favourites) as saves')
            ->get()->keyBy('listing_id');
        $recent = [];
        foreach (ListingDailyStat::query()->whereIn('listing_id', $ids)->where('date', '>=', $dates[0])->get(['listing_id', 'date', 'views']) as $row) {
            $recent[$row->listing_id][substr((string) $row->date, 0, 10)] = $row->views;
        }

        foreach ($ids as $id) {
            $total = $totals->get($id);
            $month = $months->get($id);
            $this->loaded[$id] = [
                'views' => (int) ($total->views ?? 0) + (int) ($month->views ?? 0),
                'reveals' => (int) ($total->reveals ?? 0) + (int) ($month->reveals ?? 0),
                'whatsapp' => (int) ($total->whatsapp ?? 0) + (int) ($month->whatsapp ?? 0),
                'chats' => (int) ($total->chats ?? 0) + (int) ($month->chats ?? 0),
                // Saves less removals; never below none, for saves made before counting began.
                'saves' => max(0, (int) ($total->saves ?? 0) + (int) ($month->saves ?? 0)),
                'days' => array_map(static fn (string $date): array => ['date' => $date, 'views' => (int) ($recent[$id][$date] ?? 0)], $dates),
            ];
        }
    }

    /** @return Figures */
    public function of(int $listingId): array
    {
        $this->preload([$listingId]);

        return $this->loaded[$listingId];
    }
}
