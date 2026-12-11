<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\Checkout;
use App\Modules\Billing\Actions\PromotionSlots;
use App\Modules\Billing\Contracts\Credits;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Contracts\PromoCodes;
use App\Modules\Billing\Gateways\Gateways;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The boosts a member can buy for their own ad (K-6-07), while `member_checkout` is on: each with
 * its price for the ad's category, the free boosts of that kind they have (K-6-10), and when it
 * would start (a Top ad or Featured place may have to wait for a free place, BR8).
 */
final readonly class MyBoostsController
{
    public function __construct(
        private Checkout $checkout,
        private PriceBook $prices,
        private Credits $credits,
        private PromoCodes $promos,
        private PromotionSlots $slots,
        private Gateways $gateways,
        private Features $features,
    ) {}

    /** The boosts on offer for one of the member's ads. */
    public function offer(Request $request, string $id): JsonResponse
    {
        $memberId = (int) $request->user()?->getAuthIdentifier();
        $ad = $this->checkout->ownAd($memberId, $id);
        $now = CarbonImmutable::now();

        $boosts = [];
        foreach ($this->prices->products(ProductKind::Boost) as $product) {
            if (! $product->active || $product->placement === null) {
                continue;
            }
            $price = $this->prices->priceFor($product->code, $ad->categoryId);
            $credits = $this->credits->left($memberId, $product->code);
            if ($price === null && $credits === 0) {
                continue;
            }
            $starts = $this->slots->startFor($ad, $product->placement, $product->days ?? 0, $now);
            $boosts[] = [
                'product' => $product->code,
                'name' => $product->name,
                'description' => $product->description,
                // null: once (a bump).
                'days' => $product->days === null ? null : (int) $product->days,
                // null: not sold for this ad's category; only free boosts can be used.
                'price' => $price === null ? null : ['amount_minor' => $price->amountMinor, 'currency' => $price->currency],
                // Free boosts of this kind the member can use (K-6-10).
                'credits' => $credits,
                // When it would start: later than now when every place is taken (BR8).
                'starts_at' => $starts->toIso8601ZuluString(),
            ];
        }

        return response()->json(['data' => [
            'ad' => [
                'id' => $ad->publicId,
                'title' => $ad->title,
                'live' => $ad->live(),
                'bumped_at' => $ad->bumpedAt?->toIso8601ZuluString(),
                'top_until' => $ad->topUntil?->toIso8601ZuluString(),
                'urgent_until' => $ad->urgentUntil?->toIso8601ZuluString(),
                'featured_until' => $ad->featuredUntil?->toIso8601ZuluString(),
            ],
            'boosts' => $boosts,
            // A gateway is set up: paid boosts can be bought. Free boosts work without one.
            'payments_open' => $this->gateways->current() !== null,
            // The promo code box is shown (K-6-10).
            'promo_codes' => $this->features->enabled('promo_codes'),
        ]]);
    }

    /**
     * What a promo code takes off a boost for this ad, before paying (K-6-10).
     *
     * @throws ApiException promo_unknown, promo_closed, promo_not_for_product, promo_used_up, promo_already_used (409); not_for_sale (409)
     */
    public function quote(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'product' => ['required', 'string', 'max:32'],
            'promo_code' => ['required', 'string', 'max:40'],
        ]);
        if (! $this->features->enabled('promo_codes')) {
            throw new ApiException('promo_unknown', 'billing::errors.promo_unknown', 409);
        }
        $memberId = (int) $request->user()?->getAuthIdentifier();
        $ad = $this->checkout->ownAd($memberId, $id);
        $price = $this->prices->priceFor((string) $data['product'], $ad->categoryId);
        if ($price === null) {
            throw new ApiException('not_for_sale', 'billing::errors.not_for_sale', 409);
        }
        try {
            $quote = $this->promos->check($memberId, (string) $data['promo_code'], (string) $data['product'], $price->amountMinor);
        } catch (ValidationException) {
            throw new ApiException('promo_unknown', 'billing::errors.promo_unknown', 409);
        }

        return response()->json(['data' => [
            'code' => $quote->code,
            'subtotal_minor' => $quote->subtotalMinor,
            'discount_minor' => $quote->discountMinor,
            'total_minor' => $quote->totalMinor,
            'currency' => $price->currency,
        ]]);
    }
}
