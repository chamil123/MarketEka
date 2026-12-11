<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\EndedAds;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDailyStat;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Listings\Models\ListingMonthlyStat;
use App\Shared\Retention\Holds;
use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The ads' periods (K-4-19; 11 §5).
 *
 * - drafts: an unfinished ad, 30 days after its last change.
 * - ended_ad_photos: the photo files of an ad that ended (sold, expired, deleted by its seller),
 *   90 days after it ended; the rows and their fingerprints stay, to recognise the same photos
 *   again.
 * - ended_ads: such an ad is anonymised 24 months after it ended: its text, slug, contact numbers
 *   and private details go; category, details, price, place, dates and history stay for price
 *   guidance and the moderation record.
 * - An ad staff removed under a rule keeps its text and photos as the evidence of that decision
 *   for the decision's own period (moderation_decisions, 3 years), as an erased account's do
 *   (K-4-18) [A].
 * - daily_stats: the figures' daily rows are rolled up to months after 24 months, whole months
 *   at a time; the seller's totals do not change.
 *
 * An ad under an open report, appeal or second look is held (Holds), as is one a legal hold names,
 * and every ad of a member a legal hold keeps (K-4-20).
 */
final readonly class ListingsRetention implements EndedAds, RetentionTask
{
    private const array ENDED = [ListingStatus::Sold->value, ListingStatus::Expired->value];

    public function __construct(
        private PhotoFiles $files,
        private Holds $holds,
    ) {}

    public function rules(): array
    {
        return [
            'drafts' => static fn (): int => Retention::delete(ListingDraft::query()->where('updated_at', '<', Retention::before('drafts'))),
            'ended_ad_photos' => fn (): int => $this->deletePhotos(),
            'ended_ads' => fn (): int => $this->anonymise(),
            'daily_stats' => fn (): int => $this->rollUp(),
        ];
    }

    public function endedBefore(array $listingIds, DateTimeInterface $before): array
    {
        if ($listingIds === []) {
            return [];
        }

        return self::ended($before, $before)->whereIn('id', $listingIds)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    private function deletePhotos(): int
    {
        $count = 0;
        self::ended(Retention::before('ended_ad_photos'), Retention::before('moderation_decisions'))
            ->whereNotIn('user_id', $this->holds->members())
            ->whereExists(static fn (QueryBuilder $photo) => $photo->selectRaw('1')->from('listing_media')->whereColumn('listing_media.listing_id', 'listings.id')->whereNotNull('listing_media.storage_key'))
            ->select('id')
            ->chunkById(200, function (Collection $ads) use (&$count): void {
                $ids = $this->holds->without(Holds::LISTING, $ads->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
                foreach (ListingMedia::query()->whereIn('listing_id', $ids)->whereNotNull('storage_key')->get() as $media) {
                    $this->files->delete($media);
                    $media->forceFill(['storage_key' => null, 'screen_key' => null, 'medium_key' => null, 'thumb_key' => null])->save();
                    $count++;
                }
            });

        return $count;
    }

    private function anonymise(): int
    {
        $count = 0;
        self::ended(Retention::before('ended_ads'), Retention::before('moderation_decisions'))
            ->whereNull('anonymised_at')
            ->whereNotIn('user_id', $this->holds->members())
            ->select('id')
            ->chunkById(500, function (Collection $ads) use (&$count): void {
                $ids = $this->holds->without(Holds::LISTING, $ads->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());
                // A plain update, so the ad's own last change stays as it was.
                $count += Listing::query()->withTrashed()->whereIn('id', $ids)->toBase()->update([
                    'title' => '',
                    'description' => '',
                    'text_script' => null,
                    'slug' => 'ad',
                    'contact_phone_ids' => '[]',
                    'private_values' => null,
                    'anonymised_at' => now(),
                ]);
            });

        return $count;
    }

    /** Daily rows of whole months before the period, summed into one row per ad and month. */
    private function rollUp(): int
    {
        $before = Retention::before('daily_stats')->startOfMonth()->toDateString();
        $count = 0;
        while (true) {
            $rows = ListingDailyStat::query()->where('date', '<', $before)->orderBy('listing_id')->orderBy('date')->limit(1000)->get();
            if ($rows->isEmpty()) {
                return $count;
            }
            DB::transaction(static function () use ($rows): void {
                $months = [];
                foreach ($rows as $row) {
                    $month = substr((string) $row->getRawOriginal('date'), 0, 7).'-01';
                    $sum = $months["{$row->listing_id}|{$month}"] ?? ['listing_id' => $row->listing_id, 'month' => $month, 'views' => 0, 'reveals' => 0, 'whatsapp_clicks' => 0, 'chats' => 0, 'favourites' => 0];
                    foreach (['views', 'reveals', 'whatsapp_clicks', 'chats', 'favourites'] as $figure) {
                        $sum[$figure] += (int) $row->{$figure};
                    }
                    $months["{$row->listing_id}|{$month}"] = $sum;
                }
                foreach ($months as $sum) {
                    $existing = ListingMonthlyStat::query()->where('listing_id', $sum['listing_id'])->where('month', $sum['month'])->first();
                    if ($existing === null) {
                        ListingMonthlyStat::query()->insert($sum);

                        continue;
                    }
                    ListingMonthlyStat::query()->where('listing_id', $sum['listing_id'])->where('month', $sum['month'])->update([
                        'views' => $existing->views + $sum['views'],
                        'reveals' => $existing->reveals + $sum['reveals'],
                        'whatsapp_clicks' => $existing->whatsapp_clicks + $sum['whatsapp_clicks'],
                        'chats' => $existing->chats + $sum['chats'],
                        'favourites' => $existing->favourites + $sum['favourites'],
                    ]);
                }
                foreach ($rows->groupBy('listing_id') as $listingId => $days) {
                    ListingDailyStat::query()->where('listing_id', $listingId)
                        ->whereIn('date', $days->map(static fn (ListingDailyStat $day): string => (string) $day->getRawOriginal('date'))->all())
                        ->delete();
                }
            });
            $count += $rows->count();
        }
    }

    /**
     * Ads that ended before the moment: sold or expired then (the history's last move, with none
     * since), or deleted by their seller before it. An ad removed under a rule counts from its
     * removal, against its own moment.
     *
     * @return Builder<Listing>
     */
    private static function ended(DateTimeInterface $before, DateTimeInterface $removedBefore): Builder
    {
        $endedBy = static fn (DateTimeInterface $moment) => static fn (QueryBuilder $history) => $history->selectRaw('1')->from('listing_status_history')
            ->whereColumn('listing_status_history.listing_id', 'listings.id')->whereColumn('listing_status_history.to_status', 'listings.status')
            ->where('listing_status_history.created_at', '<', $moment);
        $movedSince = static fn (DateTimeInterface $moment) => static fn (QueryBuilder $history) => $history->selectRaw('1')->from('listing_status_history')
            ->whereColumn('listing_status_history.listing_id', 'listings.id')->where('listing_status_history.created_at', '>=', $moment);

        return Listing::query()->withTrashed()->where(static function (Builder $query) use ($before, $removedBefore, $endedBy, $movedSince): void {
            $query->where(static fn (Builder $removed) => $removed->where('status', ListingStatus::Removed->value)->whereExists($endedBy($removedBefore))->whereNotExists($movedSince($removedBefore)))
                ->orWhere(static fn (Builder $deleted) => $deleted->where('status', '!=', ListingStatus::Removed->value)->whereNotNull('deleted_at')->where('deleted_at', '<', $before))
                ->orWhere(static fn (Builder $over) => $over->whereNull('deleted_at')->whereIn('status', self::ENDED)->whereExists($endedBy($before))->whereNotExists($movedSince($before)));
        });
    }
}
