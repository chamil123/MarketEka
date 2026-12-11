<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\PriceData;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Product;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Listings\Contracts\PromotableAd;
use App\Shared\Http\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Creates an order for one boost on an ad (K-6-02), at the price in force for the ad's category,
 * or for a business plan (K-6-09), with the dates it will run (MR2: shown before paying). The
 * same idempotency key gives back the same order, so a repeated tap or a retried request never
 * buys twice. With an offer, or one of the member's free credits, the whole price is the
 * discount and the order completes at once; a promo code takes off what it gives (K-6-10), and
 * what is left waits for its payment.
 */
final readonly class PlaceOrder
{
    public function __construct(
        private PriceBook $prices,
        private PromotionSlots $slots,
        private Markets $markets,
        private Settle $settle,
        private BusinessPlans $plans,
        private EloquentPromoCodes $promos,
        private EloquentCredits $credits,
    ) {}

    public function boost(int $memberId, PromotableAd $ad, string $productCode, string $idempotencyKey, ?OrderOffer $offer = null, ?int $grantedBy = null, ?string $reason = null, ?string $promoCode = null, bool $useCredit = false): Order
    {
        $existing = $this->existing($memberId, $idempotencyKey);
        if ($existing !== null) {
            return $existing;
        }
        $product = Product::query()->where('market_id', $this->markets->default()->id)->where('code', $productCode)->first();
        if ($product === null || $product->status !== Product::ACTIVE || $product->kind !== ProductKind::Boost || $product->placement === null) {
            throw new ApiException('not_for_sale', 'billing::errors.not_for_sale', 409);
        }
        $price = $this->prices->priceFor($productCode, $ad->categoryId);
        if ($price === null && $offer === null && ! $useCredit) {
            throw new ApiException('not_for_sale', 'billing::errors.not_for_sale', 409);
        }
        $days = $product->duration_days ?? 0;
        $start = $this->slots->startFor($ad, $product->placement, $days, CarbonImmutable::now());
        $end = $product->placement->lasts() ? $start->addDays($days) : $start;

        return $this->create($memberId, null, $idempotencyKey, $offer, $grantedBy, $reason, $product, $price, $ad->listingId, $start, $end, $promoCode, $useCredit);
    }

    /**
     * Creates an order for a business plan (K-6-09): a prepaid period that starts when the plans
     * the business has run out, or now (MR3: nothing renews by itself). The caller checks that the
     * business is verified.
     */
    public function plan(int $memberId, int $businessId, string $productCode, string $idempotencyKey, ?OrderOffer $offer = null, ?int $grantedBy = null, ?string $reason = null, ?string $promoCode = null): Order
    {
        $existing = $this->existing($memberId, $idempotencyKey);
        if ($existing !== null) {
            return $existing;
        }
        $product = Product::query()->where('market_id', $this->markets->default()->id)->where('code', $productCode)->first();
        if ($product === null || $product->status !== Product::ACTIVE || $product->kind !== ProductKind::Plan || $product->plan_id === null || $product->duration_days === null) {
            throw new ApiException('not_for_sale', 'billing::errors.not_for_sale', 409);
        }
        $price = $this->prices->priceFor($productCode, null);
        if ($price === null && $offer === null) {
            throw new ApiException('not_for_sale', 'billing::errors.not_for_sale', 409);
        }
        $now = CarbonImmutable::now();
        $start = $this->plans->runEnd($businessId)?->max($now) ?? $now;

        return $this->create($memberId, $businessId, $idempotencyKey, $offer, $grantedBy, $reason, $product, $price, null, $start, $start->addDays($product->duration_days), $promoCode);
    }

    /**
     * One order of one item. With an offer or a credit the whole price is the discount; with a
     * promo code, what the code takes off. An order that costs nothing completes at once.
     */
    private function create(int $memberId, ?int $businessId, string $idempotencyKey, ?OrderOffer $offer, ?int $grantedBy, ?string $reason, Product $product, ?PriceData $price, ?int $listingId, CarbonImmutable $start, CarbonImmutable $end, ?string $promoCode = null, bool $useCredit = false): Order
    {
        if ($offer !== null && ($promoCode !== null || $useCredit)) {
            throw new LogicException('An offer is not combined with a promo code or a credit.');
        }
        if ($promoCode !== null && $useCredit) {
            throw new ApiException('promo_with_credit', 'billing::errors.promo_with_credit', 409);
        }
        $market = $this->markets->default();
        $subtotal = $price === null ? 0 : $price->amountMinor;

        try {
            $order = DB::transaction(function () use ($market, $memberId, $businessId, $idempotencyKey, $offer, $grantedBy, $reason, $subtotal, $product, $price, $listingId, $start, $end, $promoCode, $useCredit): Order {
                $promo = $promoCode === null ? null : $this->promos->usable($memberId, $promoCode, $product->code);
                $discount = match (true) {
                    $offer !== null, $useCredit => $subtotal,
                    $promo !== null => $promo->discountOn($subtotal),
                    default => 0,
                };
                $order = Order::query()->create([
                    'market_id' => $market->id,
                    'user_id' => $memberId,
                    'business_id' => $businessId,
                    'status' => OrderStatus::Pending,
                    'subtotal_minor' => $subtotal,
                    'discount_minor' => $discount,
                    'tax_minor' => 0,
                    'total_minor' => $subtotal - $discount,
                    'currency' => (string) $market->currency->code,
                    'idempotency_key' => $idempotencyKey,
                    'offer' => $offer ?? ($useCredit ? OrderOffer::Credit : ($promo !== null ? OrderOffer::PromoCode : null)),
                    'promo_code_id' => $promo?->id,
                    'granted_by' => $grantedBy,
                    'grant_reason' => $reason,
                ]);
                $order->items()->create([
                    'product_id' => $product->id,
                    'price_id' => $price?->id,
                    'listing_id' => $listingId,
                    'unit_price_minor' => $subtotal,
                    'quantity' => 1,
                    'starts_at' => $start,
                    'ends_at' => $end,
                ]);
                if ($useCredit) {
                    $this->credits->spend($memberId, $product->id, $order->id);
                }

                return $order;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->existing($memberId, $idempotencyKey) ?? throw new ApiException('idempotency_conflict', 'billing::errors.idempotency_conflict', 409);
        }

        if ($order->total_minor === 0) {
            $this->settle->paid($order);
        }

        return $order->refresh();
    }

    private function existing(int $memberId, string $key): ?Order
    {
        $order = Order::query()->where('idempotency_key', $key)->first();
        if ($order !== null && $order->user_id !== $memberId) {
            throw new ApiException('idempotency_conflict', 'billing::errors.idempotency_conflict', 409);
        }

        return $order;
    }
}
