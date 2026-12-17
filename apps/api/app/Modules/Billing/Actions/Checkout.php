<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\GatewayBuyer;
use App\Modules\Billing\Contracts\GatewayCheckout;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\PromoCodes;
use App\Modules\Billing\Gateways\Gateways;
use App\Modules\Billing\Models\Order;
use App\Modules\Business\Contracts\BusinessData;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Identity\Contracts\MemberData;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Modules\Listings\Contracts\PromotableAd;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;

/**
 * A member buys a boost for their own live ad (K-6-07): with a promo code (while `promo_codes` is
 * on), or with one of their free boosts (K-6-10). The owner of a verified business buys a plan for
 * it the same way (K-6-09), from when its plans run out. An order that costs nothing completes at
 * once; a paid one goes to the gateway's page (K-6-03), and comes back to the website's order page,
 * which waits for the gateway's own word.
 */
final readonly class Checkout
{
    public function __construct(
        private PlaceOrder $place,
        private AdPlacements $placements,
        private PriceBook $prices,
        private PromoCodes $promos,
        private Gateways $gateways,
        private Members $members,
        private Features $features,
        private Businesses $businesses,
        private BankTransfers $bank,
    ) {}

    /** The member's own verified business, or 404. */
    public function ownBusiness(int $memberId): BusinessData
    {
        $business = $this->businesses->ownedBy($memberId);
        if ($business === null || $business->verification !== 'verified') {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return $business;
    }

    /**
     * `$byBank` (K-6-13): the order waits for a bank transfer with its reference; nothing is sent
     * to the gateway's page.
     *
     * @return array{order: Order, checkout: GatewayCheckout|null}
     */
    public function plan(int $memberId, string $productCode, string $key, ?string $promoCode, Locale $locale, bool $byBank = false): array
    {
        $business = $this->ownBusiness($memberId);
        if ($promoCode !== null && ! $this->features->enabled('promo_codes')) {
            throw new ApiException('promo_unknown', 'billing::errors.promo_unknown', 409);
        }
        $price = $this->prices->priceFor($productCode, null);
        $product = $this->prices->product($productCode);
        if ($price === null || $product === null || $product->planCode === null) {
            throw new ApiException('not_for_sale', 'billing::errors.not_for_sale', 409);
        }
        $total = $promoCode === null ? $price->amountMinor : $this->promos->check($memberId, $promoCode, $productCode, $price->amountMinor)->totalMinor;
        if ($byBank && ! $this->bank->open()) {
            throw new ApiException('bank_transfer_closed', 'billing::errors.bank_transfer_closed', 409);
        }
        if (! $byBank && $this->gateways->current() === null && $total !== 0) {
            throw new ApiException('payments_closed', 'billing::errors.payments_closed', 409);
        }

        $order = $this->place->plan($memberId, $business->id, $productCode, $key, promoCode: $promoCode);
        if ($byBank) {
            // An order that cost nothing is done already; one placed before with this key keeps its way.
            return ['order' => $order->pay_by === null ? $this->bank->start($order) : $order, 'checkout' => null];
        }
        if ($order->pay_by !== null) {
            return ['order' => $order, 'checkout' => null];
        }

        return ['order' => $order, 'checkout' => $order->status === OrderStatus::Pending ? $this->checkout($order, $locale) : null];
    }

    /** The member's own ad, or 404. */
    public function ownAd(int $memberId, string $adPublicId): PromotableAd
    {
        $ad = $this->placements->find($adPublicId);
        if ($ad === null || $ad->sellerId !== $memberId) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return $ad;
    }

    /** @return array{order: Order, checkout: GatewayCheckout|null} */
    public function boost(int $memberId, string $adPublicId, string $productCode, string $key, ?string $promoCode, bool $useCredit, Locale $locale): array
    {
        $ad = $this->ownAd($memberId, $adPublicId);
        if (! $ad->live()) {
            throw new ApiException('ad_not_live', 'billing::errors.boost_not_live', 409);
        }
        if ($promoCode !== null && ! $this->features->enabled('promo_codes')) {
            throw new ApiException('promo_unknown', 'billing::errors.promo_unknown', 409);
        }
        // A paid order needs a gateway: known before the order is made, so none is left waiting.
        if (! $useCredit && $this->gateways->current() === null && $this->totalOf($memberId, $ad, $productCode, $promoCode) !== 0) {
            throw new ApiException('payments_closed', 'billing::errors.payments_closed', 409);
        }

        $order = $this->place->boost($memberId, $ad, $productCode, $key, promoCode: $promoCode, useCredit: $useCredit);

        return ['order' => $order, 'checkout' => $order->status === OrderStatus::Pending ? $this->checkout($order, $locale) : null];
    }

    /** The gateway's page for a pending order: again after a cancelled or failed try. */
    public function checkout(Order $order, Locale $locale): GatewayCheckout
    {
        $gateway = $this->gateways->current();
        if ($gateway === null) {
            throw new ApiException('payments_closed', 'billing::errors.payments_closed', 409);
        }
        if ($order->status !== OrderStatus::Pending || $order->total_minor === 0) {
            throw new ApiException('order_not_payable', 'billing::errors.order_not_payable', 409);
        }
        $page = rtrim((string) config('messaging.website_url'), '/')."/{$locale->value}/account/orders/{$order->public_id}";

        return $gateway->checkout(EloquentOrders::data($order->loadMissing('items.product')), $this->buyer($this->members->find($order->user_id)), $page, $page.'?cancelled=1');
    }

    /** What the order would cost, or null when the boost has no price for the ad. */
    public function totalOf(int $memberId, PromotableAd $ad, string $productCode, ?string $promoCode): ?int
    {
        $price = $this->prices->priceFor($productCode, $ad->categoryId);
        if ($price === null) {
            return null;
        }

        return $promoCode === null ? $price->amountMinor : $this->promos->check($memberId, $promoCode, $productCode, $price->amountMinor)->totalMinor;
    }

    /**
     * What the gateway's page asks for, from what the member gave Marketeka [A]: their name, their
     * verified email (else Marketeka's billing address, `billing.buyer_email`), their first verified
     * number. No street address is kept, so "Sri Lanka" is sent [NV: PayHere's checks].
     */
    private function buyer(?MemberData $member): GatewayBuyer
    {
        $name = preg_split('/\s+/u', trim((string) $member?->displayName), 2) ?: [];
        $e164 = $member === null ? '' : (string) (array_values($member->verifiedPhones)[0] ?? '');
        $phone = str_starts_with($e164, '+94') ? '0'.substr($e164, 3) : $e164;

        return new GatewayBuyer(
            firstName: ($name[0] ?? '') !== '' ? $name[0] : 'Marketeka',
            lastName: ($name[1] ?? '') !== '' ? $name[1] : 'Member',
            email: $member->verifiedEmail ?? (string) config('billing.buyer_email'),
            phone: $phone,
            address: 'Sri Lanka',
            city: 'Sri Lanka',
        );
    }
}
