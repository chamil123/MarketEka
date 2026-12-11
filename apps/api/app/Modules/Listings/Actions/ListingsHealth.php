<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\ReviewQueue;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDailyStat;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\Health\Health;
use App\Shared\Health\HealthFigures;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The ads' figures for the health dashboard (K-4-22, ADM-08): new ads, ads published, ads that got
 * a response within 7 days (08 §2 O2), and the review queue as it stands.
 */
final class ListingsHealth implements HealthFigures
{
    /** How long after going live a contact counts as a response (08 §2 O2). */
    private const int RESPONSE_DAYS = 7;

    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            // Sent for the first time: out of their draft, to review (or on the site, when the rules approve).
            'ads.submitted' => self::changes($from, $to)->where('from_status', ListingStatus::Draft->value)
                ->whereIn('to_status', [ListingStatus::PendingReview->value, ListingStatus::Live->value])->count(),
            // Put on the site by a review (staff or the rules), first time or after a change.
            'ads.published' => self::changes($from, $to)->where('to_status', ListingStatus::Live->value)
                ->whereIn('from_status', [ListingStatus::PendingReview->value, ListingStatus::Draft->value])->count(),
            'ads.responded_share' => $this->respondedShare($from, $to),
        ];
    }

    public function now(): array
    {
        $waiting = Listing::query()->where('status', ListingStatus::PendingReview->value);
        $byQueue = (clone $waiting)->selectRaw('review_queue, COUNT(*) AS total')->groupBy('review_queue')->pluck('total', 'review_queue');
        $count = static fn (?string $queue): int => (int) ($byQueue[$queue ?? ''] ?? 0);

        $oldest = (clone $waiting)->select(['sent_at' => ListingStatusChange::query()->select('created_at')->whereColumn('listing_id', 'listings.id')
            ->where('to_status', ListingStatus::PendingReview->value)->orderByDesc('id')->limit(1)])
            ->orderBy('sent_at')->value('sent_at');

        return [
            'ads.live' => Listing::query()->where('status', ListingStatus::Live->value)->count(),
            'queue.waiting' => (int) $byQueue->sum(),
            // An ad the risk rules have not looked at yet waits with the high-risk ones (ReviewQueue::rank).
            'queue.high_risk' => $count(ReviewQueue::HighRisk->value) + $count(null),
            'queue.new_seller' => $count(ReviewQueue::NewSeller->value),
            'queue.standard' => $count(ReviewQueue::Standard->value),
            'queue.oldest_minutes' => is_string($oldest) ? (int) CarbonImmutable::parse($oldest, 'UTC')->diffInMinutes(CarbonImmutable::now()) : null,
        ];
    }

    /**
     * Of the ads that first went live in the period a week earlier, the share whose number was
     * shown, whose WhatsApp was opened, or that got a chat, within 7 days (by whole days of the
     * ads' daily counts, K-4-16). Null when none went live then.
     */
    private function respondedShare(CarbonImmutable $from, CarbonImmutable $to): ?float
    {
        $windowFrom = $from->subDays(self::RESPONSE_DAYS);
        $windowTo = $to->subDays(self::RESPONSE_DAYS);

        $candidates = ListingStatusChange::query()->where('to_status', ListingStatus::Live->value)
            ->where('created_at', '>=', $windowFrom)->where('created_at', '<', $windowTo)
            ->distinct()->pluck('listing_id')->all();
        if ($candidates === []) {
            return null;
        }

        // Each ad's first time live; one live before the window is not new.
        $firstLive = [];
        foreach (array_chunk($candidates, 500) as $chunk) {
            $rows = ListingStatusChange::query()->where('to_status', ListingStatus::Live->value)->whereIn('listing_id', $chunk)
                ->selectRaw('listing_id, MIN(created_at) AS first_live')->groupBy('listing_id')->get();
            foreach ($rows as $row) {
                $at = CarbonImmutable::parse((string) $row->getAttribute('first_live'), 'UTC');
                if ($at >= $windowFrom) {
                    $firstLive[(int) $row->getAttribute('listing_id')] = $at;
                }
            }
        }
        if ($firstLive === []) {
            return null;
        }

        $responded = 0;
        foreach (array_chunk(array_keys($firstLive), 500, true) as $chunk) {
            $stats = ListingDailyStat::query()->whereIn('listing_id', $chunk)
                ->where('date', '>=', $windowFrom->toDateString())->where('date', '<', $to->addDay()->toDateString())
                ->whereRaw('reveals + whatsapp_clicks + chats > 0')
                ->get(['listing_id', 'date']);
            $answered = [];
            foreach ($stats as $stat) {
                $live = $firstLive[$stat->listing_id];
                $day = CarbonImmutable::parse((string) $stat->date, 'UTC');
                if ($day >= $live->startOfDay() && $day < $live->startOfDay()->addDays(self::RESPONSE_DAYS + 1)) {
                    $answered[$stat->listing_id] = true;
                }
            }
            $responded += count($answered);
        }

        return Health::share($responded, count($firstLive));
    }

    /** @return Builder<ListingStatusChange> */
    private static function changes(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return ListingStatusChange::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
    }
}
