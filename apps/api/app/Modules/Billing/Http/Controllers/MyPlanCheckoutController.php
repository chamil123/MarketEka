<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\BankTransfers;
use App\Modules\Billing\Actions\Checkout;
use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Billing\Contracts\GatewayCheckout;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Contracts\PromoCodes;
use App\Modules\Billing\Gateways\Gateways;
use App\Modules\Billing\Http\Resources\MemberOrderView;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\TooManyAttempts;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Buying a business plan on the website (K-6-09, PAY-04), while `member_checkout` and
 * `business_accounts` are on: the owner of a verified business sees the plans with their prices,
 * when a new period would start (when the plans booked run out, or now), checks a promo code
 * (K-6-10), and pays on the gateway's page (K-6-03). A plan is a prepaid period: it never renews by
 * itself (MR3).
 */
final readonly class MyPlanCheckoutController
{
    public function __construct(
        private Checkout $checkout,
        private PriceBook $prices,
        private BusinessPlans $plans,
        private PromoCodes $promos,
        private Gateways $gateways,
        private Features $features,
        private MemberOrderView $view,
        private BankTransfers $bank,
    ) {}

    /**
     * The plans on offer for the member's verified business.
     *
     * @throws ApiException not_found (404: no verified business)
     */
    public function offer(Request $request): JsonResponse
    {
        $business = $this->checkout->ownBusiness((int) $request->user()?->getAuthIdentifier());
        $now = CarbonImmutable::now();
        $current = $this->plans->current($business->id);

        return response()->json(['data' => [
            'business' => ['name' => $business->name],
            // The plan now, and when the plans booked run out.
            'plan' => [
                /** @var 'free'|'plus'|'pro' */
                'code' => $current->code,
                'name' => $current->name,
                'until' => $current->until?->toIso8601ZuluString(),
                'booked_until' => $current->runEnd?->toIso8601ZuluString(),
            ],
            'plans' => $this->choices(),
            // When a plan bought now starts: when those booked run out, or now.
            'starts_at' => ($this->plans->runEnd($business->id)?->max($now) ?? $now)->toIso8601ZuluString(),
            // A gateway is set up: plans can be bought.
            'payments_open' => $this->gateways->current() !== null,
            // A plan can be paid by bank transfer (K-6-13): send `pay_by: "bank_transfer"` with the order.
            'bank_transfer' => $this->bank->open(),
            // The promo code box is shown (K-6-10).
            'promo_codes' => $this->features->enabled('promo_codes'),
        ]]);
    }

    /**
     * What a promo code takes off a plan, before paying (K-6-10).
     *
     * @throws ApiException not_found (404); promo_unknown, promo_closed, promo_not_for_product, promo_used_up, promo_already_used, not_for_sale (409)
     */
    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product' => ['required', 'string', 'max:32'],
            'promo_code' => ['required', 'string', 'max:40'],
        ]);
        $memberId = (int) $request->user()?->getAuthIdentifier();
        $this->checkout->ownBusiness($memberId);
        if (! $this->features->enabled('promo_codes')) {
            throw new ApiException('promo_unknown', 'billing::errors.promo_unknown', 409);
        }
        $product = $this->prices->product((string) $data['product']);
        $price = $this->prices->priceFor((string) $data['product'], null);
        if ($product === null || $product->kind !== ProductKind::Plan || $price === null) {
            throw new ApiException('not_for_sale', 'billing::errors.not_for_sale', 409);
        }
        try {
            $quote = $this->promos->check($memberId, (string) $data['promo_code'], $product->code, $price->amountMinor);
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

    /**
     * Buys a plan for the member's verified business, with a promo code or without. `key` is made
     * once on the device and sent again on every retry: the same key gives the same order. 201 with
     * the order and, when it must be paid, the gateway's page (`checkout`: post `fields` to `url`).
     * With `pay_by: "bank_transfer"` (K-6-13) there is no page: the order's `bank_transfer` says
     * where to send the money and the reference to write on it, and staff record it when it arrives.
     *
     * @throws ValidationException product, promo_code, key, pay_by
     * @throws ApiException not_found (404); not_for_sale, payments_closed, bank_transfer_closed, promo_*, idempotency_conflict (409)
     * @throws TooManyAttempts checkout
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product' => ['required', 'string', 'max:32'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'pay_by' => ['sometimes', 'nullable', 'string', 'in:bank_transfer'],
        ]);
        $memberId = (int) $request->user()?->getAuthIdentifier();
        $promo = isset($data['promo_code']) && trim((string) $data['promo_code']) !== '' ? (string) $data['promo_code'] : null;
        $result = $this->checkout->plan($memberId, (string) $data['product'], 'member:'.$data['key'], $promo, Locale::current(), ($data['pay_by'] ?? null) === 'bank_transfer');

        return response()->json(['data' => [
            'order' => $this->view->of($result['order']),
            'checkout' => self::checkoutOf($result['checkout']),
        ]], 201);
    }

    /**
     * Each plan with a price now, in the request's language.
     *
     * @return list<array{product: string, name: string, description: string, plan: string, days: int, price: array{amount_minor: int, currency: string}}>
     */
    private function choices(): array
    {
        $choices = [];
        foreach ($this->prices->products(ProductKind::Plan) as $product) {
            $price = $this->prices->priceFor($product->code, null);
            if (! $product->active || $product->planCode === null || $product->days === null || $price === null) {
                continue;
            }
            $choices[] = [
                'product' => $product->code,
                'name' => $product->name,
                'description' => $product->description,
                // plus or pro.
                'plan' => $product->planCode,
                'days' => (int) $product->days,
                'price' => ['amount_minor' => (int) $price->amountMinor, 'currency' => (string) $price->currency],
            ];
        }

        return $choices;
    }

    /** @return array{method: 'GET'|'POST', url: string, fields: array<string, string>}|null */
    private static function checkoutOf(?GatewayCheckout $checkout): ?array
    {
        return $checkout === null ? null : ['method' => $checkout->method, 'url' => $checkout->url, 'fields' => $checkout->fields];
    }
}
