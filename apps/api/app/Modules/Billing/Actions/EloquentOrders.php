<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\OrderData;
use App\Modules\Billing\Contracts\OrderItemData;
use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Contracts\Orders;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\PaymentData;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\OrderItem;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Product;
use App\Modules\Billing\Models\Refund;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Orders for staff, and the staff grant (K-6-01, K-6-02). See Orders. */
final readonly class EloquentOrders implements Orders
{
    public function __construct(
        private AdPlacements $placements,
        private PlaceOrder $place,
        private Markets $markets,
        private AuditLog $audit,
        private Businesses $businesses,
        private BankTransfers $bank,
    ) {}

    public function list(TableQuery $query): TableResult
    {
        $rows = Order::query()->with('items.product');
        $status = OrderStatus::tryFrom((string) $query->filter('status'));
        if ($status !== null) {
            $rows->where('status', $status->value);
        }
        $offer = (string) $query->filter('offer');
        if ($offer === 'none') {
            $rows->whereNull('offer');
        } elseif (OrderOffer::tryFrom($offer) !== null) {
            $rows->where('offer', $offer);
        }
        $query->applySearch($rows, ['public_id', 'pay_reference']);
        $query->applySort($rows, ['created_at' => 'created_at', 'total' => 'total_minor']);

        return $query->paginate($rows, static fn (Order $order): OrderData => self::data($order));
    }

    public function find(string $publicId): ?OrderData
    {
        $order = Order::query()->with('items.product')->where('public_id', $publicId)->first();

        return $order === null ? null : self::data($order);
    }

    public function grantBoost(string $listingPublicId, string $productCode, int $staffId, string $reason): OrderData
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => trans('billing::errors.reason_required')]);
        }
        $ad = $this->placements->find($listingPublicId);
        if ($ad === null || ! $ad->live()) {
            throw ValidationException::withMessages(['listing' => trans('billing::errors.ad_not_live')]);
        }
        $product = Product::query()->where('market_id', $this->markets->default()->id)->where('code', $productCode)->first();
        if ($product === null || $product->status !== Product::ACTIVE || $product->kind !== ProductKind::Boost) {
            throw ValidationException::withMessages(['product' => trans('billing::errors.product_unknown')]);
        }

        $order = DB::transaction(function () use ($ad, $productCode, $staffId, $reason): Order {
            $order = $this->place->boost($ad->sellerId, $ad, $productCode, 'grant:'.Str::ulid(), OrderOffer::StaffGrant, $staffId, $reason);
            $item = $order->items()->first();
            $this->audit->record('billing.order.granted', 'order', $order->id, after: [
                'member' => $order->user_id,
                'listing' => $ad->publicId,
                'product' => $productCode,
                'price_minor' => $order->subtotal_minor,
                'starts_at' => $item?->starts_at?->toIso8601String(),
                'ends_at' => $item?->ends_at?->toIso8601String(),
            ], reason: $reason, actor: Actor::staff($staffId));

            return $order;
        });

        return self::data($order->load('items.product'));
    }

    public function grantPlan(int $businessId, string $productCode, int $staffId, string $reason): OrderData
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => trans('billing::errors.reason_required')]);
        }
        $business = $this->businesses->find($businessId);
        if ($business === null || $business->verification !== 'verified' || $business->status !== 'active') {
            throw ValidationException::withMessages(['business' => trans('billing::errors.business_not_verified')]);
        }
        $product = Product::query()->where('market_id', $this->markets->default()->id)->where('code', $productCode)->first();
        if ($product === null || $product->status !== Product::ACTIVE || $product->kind !== ProductKind::Plan) {
            throw ValidationException::withMessages(['product' => trans('billing::errors.product_unknown')]);
        }

        $order = DB::transaction(function () use ($business, $productCode, $staffId, $reason): Order {
            $order = $this->place->plan($business->ownerId, $business->id, $productCode, 'grant:'.Str::ulid(), OrderOffer::StaffGrant, $staffId, $reason);
            $item = $order->items()->first();
            $this->audit->record('billing.order.granted', 'order', $order->id, after: [
                'member' => $order->user_id,
                'business' => $business->publicId,
                'product' => $productCode,
                'price_minor' => $order->subtotal_minor,
                'starts_at' => $item?->starts_at?->toIso8601String(),
                'ends_at' => $item?->ends_at?->toIso8601String(),
            ], reason: $reason, actor: Actor::staff($staffId));

            return $order;
        });

        return self::data($order->load('items.product'));
    }

    public function confirmBankTransfer(string $orderPublicId, int $staffId, string $bankReference, int $amountRupees, string $receivedOn): OrderData
    {
        $payment = $this->bank->confirm($orderPublicId, $staffId, $bankReference, $amountRupees, $receivedOn);

        return self::data(Order::query()->with('items.product')->findOrFail($payment->order_id));
    }

    public static function data(Order $order): OrderData
    {
        return new OrderData(
            id: $order->id,
            publicId: $order->public_id,
            memberId: $order->user_id,
            businessId: $order->business_id,
            status: $order->status,
            subtotalMinor: $order->subtotal_minor,
            discountMinor: $order->discount_minor,
            taxMinor: $order->tax_minor,
            totalMinor: $order->total_minor,
            currency: $order->currency,
            offer: $order->offer,
            grantedBy: $order->granted_by,
            grantReason: $order->grant_reason,
            createdAt: $order->created_at,
            paidAt: $order->paid_at,
            items: $order->items->map(static fn (OrderItem $item): OrderItemData => new OrderItemData(
                productCode: $item->product->code,
                productName: trans("billing::products.{$item->product->code}.name"),
                listingId: $item->listing_id,
                unitPriceMinor: $item->unit_price_minor,
                quantity: $item->quantity,
                startsAt: $item->starts_at,
                endsAt: $item->ends_at,
            ))->values()->all(),
            payments: $order->payments->map(static fn (Payment $payment): PaymentData => new PaymentData(
                id: $payment->id,
                gateway: $payment->gateway,
                reference: $payment->gateway_reference,
                method: $payment->method,
                amountMinor: $payment->amount_minor,
                currency: $payment->currency,
                status: $payment->status,
                feeMinor: $payment->fee_minor,
                createdAt: $payment->created_at ?? $order->created_at,
                refund: Refund::query()->where('payment_id', $payment->id)->orderByDesc('id')->value('status'),
                refundedMinor: (int) Refund::query()->where('payment_id', $payment->id)->where('status', Refund::REFUNDED)->sum('amount_minor'),
            ))->values()->all(),
            payReference: $order->pay_reference,
            awaitsBankTransfer: BankTransfers::awaiting($order),
        );
    }
}
