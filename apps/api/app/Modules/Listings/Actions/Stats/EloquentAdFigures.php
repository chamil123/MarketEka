<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions\Stats;

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Listings\Contracts\AdFigureRow;
use App\Modules\Listings\Contracts\AdFigures;
use App\Modules\Listings\Contracts\FigureCounts;
use App\Modules\Listings\Contracts\FigureReport;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDailyStat;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sellers' figures over a period, from the ads' daily rows (K-5-08). Periods are at most a few
 * months, so the monthly roll-up (K-4-19, after 24 months) is never needed here. The ads listed
 * are those with figures in the period, the most viewed first, then live ads not yet seen; at most
 * `listings.stats.report_ads`.
 */
final class EloquentAdFigures implements AdFigures
{
    private const array LANG = ['sinh' => 'si', 'taml' => 'ta', 'latn' => 'en'];

    private const string SUMS = 'sum(views) as views, sum(reveals) as reveals, sum(whatsapp_clicks) as whatsapp, sum(chats) as chats, sum(favourites) as saves';

    /** @var array<int, PostingRules|null> */
    private array $categoryRules = [];

    public function __construct(
        private readonly Markets $markets,
        private readonly Categories $categories,
    ) {}

    public function report(array $sellerIds, int $days, Locale $locale): FigureReport
    {
        $days = max(1, $days);
        $today = CarbonImmutable::now($this->markets->default()->timezone)->startOfDay();
        $from = $today->subDays($days - 1);
        $before = $from->subDays($days);
        $range = [$from->toDateString(), $today->toDateString()];

        $totals = self::counts(self::rows($sellerIds)->whereBetween('date', $range)->selectRaw(self::SUMS)->first());
        $previous = self::counts(self::rows($sellerIds)->whereBetween('date', [$before->toDateString(), $from->subDay()->toDateString()])->selectRaw(self::SUMS)->first());

        $byDate = [];
        foreach (self::rows($sellerIds)->whereBetween('date', $range)->groupBy('date')
            ->selectRaw('date, sum(views) as views, sum(reveals) + sum(whatsapp_clicks) + sum(chats) as contacts')->get() as $row) {
            $byDate[substr((string) $row->date, 0, 10)] = ['views' => (int) $row->views, 'contacts' => (int) $row->getAttribute('contacts')];
        }
        $series = [];
        for ($day = $from; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $date = $day->toDateString();
            $series[] = ['date' => $date, 'views' => $byDate[$date]['views'] ?? 0, 'contacts' => $byDate[$date]['contacts'] ?? 0];
        }

        /** @var array<int, FigureCounts> $perAd */
        $perAd = [];
        foreach (self::rows($sellerIds)->whereBetween('date', $range)->groupBy('listing_id')->selectRaw('listing_id, '.self::SUMS)->get() as $row) {
            $perAd[(int) $row->listing_id] = self::counts($row);
        }
        uksort($perAd, static fn (int $a, int $b): int => [$perAd[$b]->views, $perAd[$b]->contacts(), $b] <=> [$perAd[$a]->views, $perAd[$a]->contacts(), $a]);

        $shownMost = max(1, (int) config('listings.stats.report_ads'));
        $unseenLive = self::ads($sellerIds)->where('status', ListingStatus::Live->value)->whereNotIn('id', array_keys($perAd) ?: [0]);
        $adsTotal = count($perAd) + (clone $unseenLive)->count();

        $listedIds = array_slice(array_keys($perAd), 0, $shownMost);
        $more = $shownMost - count($listedIds);
        if ($more > 0) {
            array_push($listedIds, ...$unseenLive->orderByDesc('published_at')->orderByDesc('id')->limit($more)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
        }

        // Live ads seen often enough, with no contact: the ones worth a look (09 §5.10).
        $minViews = max(1, (int) config('listings.stats.quiet_min_views'));
        $quietIds = array_keys(array_filter($perAd, static fn (FigureCounts $counts): bool => $counts->views >= $minViews && $counts->contacts() === 0));

        $listings = self::ads($sellerIds)->whereIn('id', array_values(array_unique([...$listedIds, ...$quietIds])) ?: [0])
            ->get(['id', 'public_id', 'slug', 'user_id', 'title', 'text_script', 'status', 'held_at', 'category_id'])->keyBy('id');
        $averages = $this->categoryViews($listings->pluck('category_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all(), $range);

        $row = function (int $id) use ($listings, $perAd, $averages, $locale): ?AdFigureRow {
            /** @var Listing|null $ad */
            $ad = $listings->get($id);
            if ($ad === null) {
                return null;
            }
            $rules = $this->rulesOf($ad->category_id);

            return new AdFigureRow(
                publicId: $ad->public_id,
                slug: $ad->slug,
                sellerId: $ad->user_id,
                title: $ad->title,
                textLang: self::LANG[$ad->text_script ?? ''] ?? null,
                status: $ad->status,
                held: $ad->held_at !== null,
                categorySlug: $rules->slug ?? '',
                categoryName: $rules?->name($locale) ?? '',
                counts: $perAd[$id] ?? new FigureCounts,
                categoryViews: $averages[$ad->category_id] ?? null,
            );
        };

        $quietMost = max(1, (int) config('listings.stats.quiet_ads'));
        $quiet = [];
        foreach ($quietIds as $id) {
            $ad = $row($id);
            if ($ad !== null && $ad->shown()) {
                $quiet[] = $ad;
            }
            if (count($quiet) >= $quietMost) {
                break;
            }
        }

        return new FigureReport(
            from: $from->toDateString(),
            to: $today->toDateString(),
            totals: $totals,
            previous: $previous,
            days: $series,
            ads: array_values(array_filter(array_map($row, $listedIds))),
            quiet: $quiet,
            adsTotal: $adsTotal,
        );
    }

    public function between(int $listingId, CarbonImmutable $from, CarbonImmutable $to): FigureCounts
    {
        return self::counts(ListingDailyStat::query()->where('listing_id', $listingId)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->selectRaw(self::SUMS)->first());
    }

    /**
     * For each category, the views an ad had on average in these days, over the ads seen at least
     * once (an ad never seen has no row, so it is not counted) [A].
     *
     * @param  list<int>  $categoryIds
     * @param  array{0: string, 1: string}  $range
     * @return array<int, int>
     */
    private function categoryViews(array $categoryIds, array $range): array
    {
        if ($categoryIds === []) {
            return [];
        }
        $averages = [];
        foreach (ListingDailyStat::query()
            ->join('listings', 'listings.id', '=', 'listing_daily_stats.listing_id')
            ->whereIn('listings.category_id', $categoryIds)
            ->whereBetween('listing_daily_stats.date', $range)
            ->where('listing_daily_stats.views', '>', 0)
            ->groupBy('listings.category_id')
            ->selectRaw('listings.category_id as category_id, sum(listing_daily_stats.views) as views, count(distinct listing_daily_stats.listing_id) as ads')
            ->get() as $row) {
            $ads = (int) $row->getAttribute('ads');
            if ($ads > 0) {
                $averages[(int) $row->getAttribute('category_id')] = (int) round((int) $row->views / $ads);
            }
        }

        return $averages;
    }

    private function rulesOf(int $categoryId): ?PostingRules
    {
        if (! array_key_exists($categoryId, $this->categoryRules)) {
            $this->categoryRules[$categoryId] = $this->categories->postingById($categoryId);
        }

        return $this->categoryRules[$categoryId];
    }

    /**
     * @param  list<int>  $sellerIds
     * @return Builder<Listing>
     */
    private static function ads(array $sellerIds): Builder
    {
        return Listing::query()->whereIn('user_id', $sellerIds === [] ? [0] : $sellerIds)->where('status', '!=', ListingStatus::Draft->value);
    }

    /**
     * The daily rows of these sellers' ads.
     *
     * @param  list<int>  $sellerIds
     * @return Builder<ListingDailyStat>
     */
    private static function rows(array $sellerIds): Builder
    {
        return ListingDailyStat::query()->whereIn('listing_id', self::ads($sellerIds)->select('id'));
    }

    private static function counts(?ListingDailyStat $row): FigureCounts
    {
        if ($row === null) {
            return new FigureCounts;
        }

        return new FigureCounts(
            views: (int) $row->views,
            reveals: (int) $row->reveals,
            whatsapp: (int) $row->getAttribute('whatsapp'),
            chats: (int) $row->chats,
            saves: max(0, (int) $row->getAttribute('saves')),
        );
    }
}
