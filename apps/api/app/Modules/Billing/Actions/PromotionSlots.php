<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\ListingPromotion;
use App\Modules\Listings\Contracts\AdPlacement;
use App\Modules\Listings\Contracts\PromotableAd;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The limited placements (BR8; 13 §4.1): at most `billing.slots.top` Top ads at once per category
 * and district, and `billing.slots.featured` Featured ads per category [A]. When they are full, a
 * boost starts when one frees up; the buyer sees that date before paying (MR2).
 */
final class PromotionSlots
{
    /**
     * When a boost bought for this ad would start: after the same placement the ad already has
     * or has booked (two in a row add up, they do not overlap), then when the slots allow.
     */
    public function startFor(PromotableAd $ad, AdPlacement $placement, int $days, CarbonImmutable $from): CarbonImmutable
    {
        if (! $placement->lasts()) {
            return $from;
        }
        $own = ListingPromotion::query()
            ->where('listing_id', $ad->listingId)
            ->where('placement', $placement->value)
            ->whereIn('status', [ListingPromotion::SCHEDULED, ListingPromotion::ACTIVE])
            ->max('ends_at');
        if (is_string($own) && CarbonImmutable::parse($own, 'UTC')->greaterThan($from)) {
            $from = CarbonImmutable::parse($own, 'UTC');
        }

        return $this->nextStart($placement, $ad->categoryId, $ad->districtId, $from, $days);
    }

    /** The first moment from `from` on when a boost of `days` fits in its slots all the way. */
    public function nextStart(AdPlacement $placement, int $categoryId, ?int $districtId, CarbonImmutable $from, int $days): CarbonImmutable
    {
        $limit = (int) config("billing.slots.{$placement->value}", 0);
        if ($limit <= 0 || ! $placement->lasts()) {
            return $from;
        }
        $query = ListingPromotion::query()
            ->where('placement', $placement->value)
            ->whereIn('status', [ListingPromotion::SCHEDULED, ListingPromotion::ACTIVE])
            ->where('category_id', $categoryId)
            ->where('ends_at', '>', $from);
        if ($placement === AdPlacement::Top) {
            $districtId === null ? $query->whereNull('district_id') : $query->where('district_id', $districtId);
        }
        /** @var Collection<int, ListingPromotion> $taken */
        $taken = $query->get(['starts_at', 'ends_at']);

        $candidates = $taken->map(static fn (ListingPromotion $p): CarbonImmutable => $p->ends_at)
            ->push($from)
            ->filter(static fn (CarbonImmutable $t): bool => ! $t->lessThan($from))
            ->sortBy(static fn (CarbonImmutable $t): int => $t->getTimestamp())
            ->values();

        foreach ($candidates as $start) {
            if (self::peak($taken, $start, $start->addDays($days)) < $limit) {
                return $start;
            }
        }

        // After the last booking ends nothing overlaps: the last candidate always fits.
        return $candidates->last() ?? $from;
    }

    /**
     * The most boosts running at one moment between start and end. The count only rises where
     * one starts, so it is enough to look at `start` and at each start inside the window.
     *
     * @param  Collection<int, ListingPromotion>  $taken
     */
    private static function peak(Collection $taken, CarbonImmutable $start, CarbonImmutable $end): int
    {
        $moments = $taken->map(static fn (ListingPromotion $p): CarbonImmutable => $p->starts_at)
            ->filter(static fn (CarbonImmutable $t): bool => $t->greaterThan($start) && $t->lessThan($end))
            ->push($start);

        return (int) $moments->map(static fn (CarbonImmutable $at): int => $taken->filter(
            static fn (ListingPromotion $p): bool => ! $p->starts_at->greaterThan($at) && $p->ends_at->greaterThan($at),
        )->count())->max();
    }
}
