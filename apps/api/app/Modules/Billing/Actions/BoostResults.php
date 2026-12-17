<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\ListingPromotion;
use App\Modules\Billing\Models\Product;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Listings\Contracts\AdFigures;
use App\Modules\Listings\Contracts\AdPlacement;
use Carbon\CarbonImmutable;

/**
 * What each boost of an ad did (K-5-08, BIZ-04; 04 "proof of delivery for every rupee"): the ad's
 * figures on the days it ran, and on as many days just before it began, to compare. Days are the
 * market's days, the start's day and the last day included. A boost still running counts up to
 * today. A bump has no length: its days are the day it ran and the `billing.results.bump_days` - 1
 * after [A]. Cancelled and refunded boosts, and those not yet begun, are left out.
 *
 * @phpstan-type Counts array{views: int, reveals: int, whatsapp: int, chats: int, saves: int, contacts: int}
 */
final readonly class BoostResults
{
    public function __construct(
        private AdFigures $figures,
        private Markets $markets,
    ) {}

    /**
     * The ad's boosts that have begun, the latest first, at most `billing.results.shown`.
     *
     * @return list<array{product: string, name: string, placement: string, starts_at: string, ends_at: string, running: bool, days: int, before: Counts, during: Counts}>
     */
    public function of(int $listingId): array
    {
        $zone = $this->markets->default()->timezone;
        $now = CarbonImmutable::now();
        $today = $now->setTimezone($zone)->startOfDay();
        $bumpDays = max(1, (int) config('billing.results.bump_days'));

        $promotions = ListingPromotion::query()->where('listing_id', $listingId)
            ->whereNotIn('status', [ListingPromotion::CANCELLED, ListingPromotion::REFUNDED, ListingPromotion::SCHEDULED])
            ->where('starts_at', '<=', $now)
            ->orderByDesc('starts_at')->orderByDesc('id')
            ->limit(max(1, (int) config('billing.results.shown')))->get();
        $codes = Product::query()->whereIn('id', $promotions->pluck('product_id')->all() ?: [0])->pluck('code', 'id');

        $results = [];
        foreach ($promotions as $promotion) {
            $first = $promotion->starts_at->setTimezone($zone)->startOfDay();
            $last = $promotion->placement === AdPlacement::Bump
                ? $first->addDays($bumpDays - 1)
                : $promotion->ends_at->setTimezone($zone)->subSecond()->startOfDay();
            $running = $last->greaterThan($today);
            if ($running) {
                $last = $today;
            }
            $days = (int) $first->diffInDays($last) + 1;
            $code = (string) ($codes[$promotion->product_id] ?? '');

            $results[] = [
                'product' => $code,
                'name' => $code === '' ? '' : trans("billing::products.{$code}.name"),
                'placement' => $promotion->placement->value,
                'starts_at' => $promotion->starts_at->toIso8601ZuluString(),
                'ends_at' => $promotion->ends_at->toIso8601ZuluString(),
                'running' => $running,
                'days' => $days,
                'before' => $this->figures->between($listingId, $first->subDays($days), $first->subDay())->toArray(),
                'during' => $this->figures->between($listingId, $first, $last)->toArray(),
            ];
        }

        return $results;
    }
}
