<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Events\BusinessPlanBooked;
use App\Modules\Billing\Models\ListingPromotion;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\OrderItem;
use App\Modules\Listings\Contracts\AdPlacement;
use App\Modules\Listings\Contracts\AdPlacements;
use Carbon\CarbonImmutable;

/**
 * Delivers a paid order (K-6-01): each boost becomes a promotion on its ad, each plan a period
 * of the business's (K-6-09). A boost that starts now is put on the ad at once; a later one when
 * `billing:promotions` reaches its time. If its slot was taken between the quote and the payment,
 * it starts at the next free moment and the item's dates say so. An ad off the site when it is paid
 * for makes the boost wait, or come back (FairDelivery, K-6-08).
 */
final readonly class Fulfilment
{
    public function __construct(
        private AdPlacements $placements,
        private PromotionSlots $slots,
        private BusinessPlans $plans,
        private FairDelivery $fair,
    ) {}

    public function deliver(Order $order): void
    {
        $order->loadMissing('items.product.plan');
        foreach ($order->items as $item) {
            if ($item->product->kind === ProductKind::Boost && $item->listing_id !== null && $item->product->placement !== null) {
                $this->boost($item, $item->product->placement, $item->product->duration_days ?? 0);
            }
            if ($item->product->kind === ProductKind::Plan && $order->business_id !== null && $item->product->plan !== null) {
                $this->plan($order, $item, $order->business_id, $item->product->plan->code, $item->product->duration_days ?? 0);
            }
        }
    }

    /**
     * A plan period (K-6-09) starts when the business's other plans run out, or now: another
     * may have been paid between this order's quote and its payment.
     */
    private function plan(Order $order, OrderItem $item, int $businessId, string $planCode, int $days): void
    {
        $now = CarbonImmutable::now();
        $start = $this->plans->runEnd($businessId, exceptItemId: $item->id)?->max($now) ?? $now;
        $end = $start->addDays($days);
        $item->update(['starts_at' => $start, 'ends_at' => $end]);
        event(new BusinessPlanBooked($order->user_id, $businessId, $planCode, $start, $end, $order->offer?->value));
    }

    private function boost(OrderItem $item, AdPlacement $placement, int $days): void
    {
        $ad = $this->placements->findById((int) $item->listing_id);
        $now = CarbonImmutable::now();
        // Paid for while the ad is off the site, or gone: it waits, or comes back (K-6-08).
        if ($ad === null || ! $ad->live()) {
            $this->fair->notLive($item, $placement, $ad, $days, $now);

            return;
        }

        if (! $placement->lasts()) {
            $this->placements->bump($ad->listingId);
            $item->update(['starts_at' => $now, 'ends_at' => $now]);
            $this->record($item, $placement, $ad->categoryId, $ad->districtId, $now, $now, ListingPromotion::ENDED);

            return;
        }

        $from = $item->starts_at !== null && $item->starts_at->greaterThan($now) ? $item->starts_at : $now;
        $start = $this->slots->startFor($ad, $placement, $days, $from);
        $end = $start->addDays($days);
        $item->update(['starts_at' => $start, 'ends_at' => $end]);
        $running = ! $start->greaterThan($now);
        $this->record($item, $placement, $ad->categoryId, $ad->districtId, $start, $end, $running ? ListingPromotion::ACTIVE : ListingPromotion::SCHEDULED);
        if ($running) {
            $this->placements->place($ad->listingId, $placement, $end);
        }
    }

    private function record(OrderItem $item, AdPlacement $placement, int $categoryId, ?int $districtId, CarbonImmutable $start, CarbonImmutable $end, string $status): void
    {
        ListingPromotion::query()->create([
            'listing_id' => $item->listing_id,
            'product_id' => $item->product_id,
            'placement' => $placement,
            'order_item_id' => $item->id,
            'category_id' => $categoryId,
            'district_id' => $districtId,
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => $status,
        ]);
    }
}
