<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\Audit\ActorType;
use App\Shared\Settings\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * How long review usually takes, for "We review new ads. Today's usual time: about 20 minutes"
 * (09 §5.5 step 5): the median time from sending an ad to a staff decision over the last 7 days.
 * Until there are enough decisions to measure, the `review_minutes` setting stands in. Rounded up
 * to 5 minutes, and kept for 10 minutes.
 */
final class ReviewTimes
{
    /** Decisions needed before the measured time replaces the setting. */
    private const int SAMPLES = 10;

    public function __construct(private readonly Settings $settings) {}

    public function usualMinutes(): int
    {
        return (int) Cache::remember('listings.review_minutes', 600, fn (): int => $this->measure() ?? (int) $this->settings->get('review_minutes'));
    }

    private function measure(): ?int
    {
        $decisions = ListingStatusChange::query()
            ->where('actor_type', ActorType::Staff->value)
            ->where('from_status', ListingStatus::PendingReview->value)
            ->whereIn('to_status', [ListingStatus::Live->value, ListingStatus::Returned->value])
            ->where('created_at', '>=', now()->subDays(7))
            ->orderByDesc('id')
            ->limit(500)
            ->get(['listing_id', 'created_at']);
        if ($decisions->count() < self::SAMPLES) {
            return null;
        }

        $sent = ListingStatusChange::query()
            ->whereIn('listing_id', $decisions->pluck('listing_id')->unique()->all())
            ->where('to_status', ListingStatus::PendingReview->value)
            ->orderBy('id')
            ->get(['listing_id', 'created_at'])
            ->groupBy('listing_id');

        $minutes = [];
        foreach ($decisions as $decision) {
            // The last time this ad was sent before the decision.
            $from = $sent->get($decision->listing_id)?->filter(static fn (ListingStatusChange $change): bool => $change->created_at <= $decision->created_at)->last();
            if ($from !== null) {
                $minutes[] = $from->created_at->diffInSeconds($decision->created_at) / 60;
            }
        }
        if (count($minutes) < self::SAMPLES) {
            return null;
        }
        sort($minutes);
        $median = $minutes[intdiv(count($minutes), 2)];

        return max(5, (int) (ceil($median / 5) * 5));
    }
}
