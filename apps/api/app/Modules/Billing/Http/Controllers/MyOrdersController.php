<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\Checkout;
use App\Modules\Billing\Contracts\GatewayCheckout;
use App\Modules\Billing\Http\Resources\MemberOrderView;
use App\Modules\Billing\Models\Order;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The member's orders (K-6-07): buying a boost for their own ad, paying on the gateway's page
 * (K-6-03), and what came of it. Every order shows here, a boost staff gave included.
 */
final readonly class MyOrdersController
{
    public function __construct(
        private Checkout $checkout,
        private MemberOrderView $view,
    ) {}

    /** The member's orders, the newest first, 20 a page. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:1000']]);
        $page = Order::query()->where('user_id', (int) $request->user()?->getAuthIdentifier())->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => $this->view->list($page->items()),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** One of the member's orders: the order page polls it until the gateway's word arrives. */
    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json(['data' => $this->view->of($this->own($request, $id))]);
    }

    /**
     * Buys a boost for one of the member's live ads: with a promo code, or with a free boost
     * (`use_credit`), not both. `key` is made once on the device and sent again on every retry:
     * the same key gives the same order. 201 with the order and, when it must be paid, the
     * gateway's page (`checkout`: post `fields` to `url`); null when it cost nothing and is done.
     *
     * @throws ValidationException ad, product, promo_code, key
     * @throws ApiException not_found (404); ad_not_live, not_for_sale, payments_closed, promo_*, promo_with_credit, no_credit, idempotency_conflict (409)
     * @throws TooManyAttempts checkout
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ad' => ['required', 'string', 'ulid'],
            'product' => ['required', 'string', 'max:32'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'use_credit' => ['sometimes', 'boolean'],
            'key' => ['required', 'string', 'min:16', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);
        $memberId = (int) $request->user()?->getAuthIdentifier();
        $promo = isset($data['promo_code']) && trim((string) $data['promo_code']) !== '' ? (string) $data['promo_code'] : null;
        $result = $this->checkout->boost($memberId, (string) $data['ad'], (string) $data['product'], 'member:'.$data['key'], $promo, (bool) ($data['use_credit'] ?? false), Locale::current());

        return response()->json(['data' => [
            'order' => $this->view->of($result['order']),
            'checkout' => self::checkoutOf($result['checkout']),
        ]], 201);
    }

    /**
     * The gateway's page for a pending order, to pay it (again, after a cancelled or failed try).
     *
     * @throws ApiException not_found (404); order_not_payable, payments_closed (409)
     * @throws TooManyAttempts checkout
     */
    public function pay(Request $request, string $id): JsonResponse
    {
        $checkout = $this->checkout->checkout($this->own($request, $id), Locale::current());

        return response()->json(['data' => self::checkoutOf($checkout)]);
    }

    private function own(Request $request, string $id): Order
    {
        return Order::query()->where('public_id', $id)->where('user_id', (int) $request->user()?->getAuthIdentifier())->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }

    /** @return array{method: 'GET'|'POST', url: string, fields: array<string, string>}|null */
    private static function checkoutOf(?GatewayCheckout $checkout): ?array
    {
        return $checkout === null ? null : ['method' => $checkout->method, 'url' => $checkout->url, 'fields' => $checkout->fields];
    }
}
