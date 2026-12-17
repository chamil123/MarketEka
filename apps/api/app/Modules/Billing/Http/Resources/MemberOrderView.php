<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Resources;

use App\Modules\Billing\Actions\BankTransfers;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Gateways\Gateways;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\ListingPromotion;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\OrderItem;
use App\Modules\Billing\Models\PromoCode;
use App\Modules\Billing\Models\Refund;
use App\Modules\Listings\Contracts\AdPlacements;

/** An order as its member sees it (K-6-07), in the request's language. */
final readonly class MemberOrderView
{
    public function __construct(
        private AdPlacements $placements,
        private Gateways $gateways,
        private BankTransfers $bank,
    ) {}

    /**
     * @return array{id: string, status: 'pending'|'paid'|'failed'|'cancelled'|'refunded', offer: string|null, promo_code: string|null, subtotal_minor: int, discount_minor: int, total_minor: int, currency: string, created_at: string, paid_at: string|null, cancelled_at: string|null, items: list<array{product: string, name: string, ad: array{id: string, title: string}|null, starts_at: string|null, ends_at: string|null, state: 'scheduled'|'active'|'waiting'|'ended'|'cancelled'|'refunded'|null, refund_on: string|null}>, can_pay: bool, bank_transfer: array{bank: string, branch: string, account_name: string, account_number: string, reference: string, amount_minor: int, currency: string, pay_until: string, confirm_days: int}|null, refunded_minor: int, invoice: array{number: string, issued_at: string}|null, credit_notes: list<array{number: string, issued_at: string}>}
     */
    public function of(Order $order): array
    {
        $order->loadMissing('items.product');
        $invoices = Invoice::query()->where('order_id', $order->id)->orderBy('id')->get(['kind', 'number', 'issued_at']);
        $invoice = $invoices->firstWhere('kind', Invoice::INVOICE);
        $states = $this->states($order);

        return [
            'id' => $order->public_id,
            'status' => $order->status->value,
            // staff_grant, launch_offer, promo_code or credit; null: paid at the price.
            'offer' => $order->offer?->value,
            'promo_code' => $this->promoCode($order),
            'subtotal_minor' => $order->subtotal_minor,
            'discount_minor' => $order->discount_minor,
            'total_minor' => $order->total_minor,
            'currency' => $order->currency,
            'created_at' => $order->created_at->toIso8601ZuluString(),
            'paid_at' => $order->paid_at?->toIso8601ZuluString(),
            'cancelled_at' => $order->cancelled_at?->toIso8601ZuluString(),
            'items' => $order->items->map(function (OrderItem $item) use ($states): array {
                $ad = $item->listing_id === null ? null : $this->placements->findById($item->listing_id);

                return [
                    'product' => $item->product->code,
                    'name' => trans("billing::products.{$item->product->code}.name"),
                    'ad' => $ad === null ? null : ['id' => $ad->publicId, 'title' => $ad->title],
                    'starts_at' => $item->starts_at?->toIso8601ZuluString(),
                    'ends_at' => $item->ends_at?->toIso8601ZuluString(),
                    // A boost's state (K-6-08): waiting while its ad is not live, refunded when it could
                    // not run as sold. Null for a plan.
                    'state' => $states[$item->id]['state'] ?? null,
                    // While it waits: when the part not run is given back if the ad is still not live.
                    'refund_on' => $states[$item->id]['refund_on'] ?? null,
                ];
            })->values()->all(),
            // Waiting for payment, and a gateway to pay on (POST /api/v1/me/orders/{id}/checkout).
            'can_pay' => $order->status === OrderStatus::Pending && $order->total_minor > 0 && $order->pay_by === null && $this->gateways->current() !== null,
            // K-6-13: the order waits for a bank transfer. Where to send the money, the reference to
            // write on it, and until when; null for every other order, and once it is paid or closed.
            'bank_transfer' => $this->bank->instructions($order),
            // Given back so far, in whole or in parts (K-6-11), by staff or by the fair-delivery rule (K-6-08).
            'refunded_minor' => (int) Refund::query()->where('order_id', $order->id)->where('status', Refund::REFUNDED)->sum('amount_minor'),
            'invoice' => $invoice === null ? null : ['number' => $invoice->number, 'issued_at' => $invoice->issued_at->toIso8601ZuluString()],
            // One per refund: a payment can be refunded in parts.
            'credit_notes' => $invoices->where('kind', Invoice::CREDIT_NOTE)
                ->map(static fn (Invoice $note): array => ['number' => $note->number, 'issued_at' => $note->issued_at->toIso8601ZuluString()])
                ->values()->all(),
        ];
    }

    /**
     * The state of each boost of the order, by order item.
     *
     * @return array<int, array{state: 'scheduled'|'active'|'waiting'|'ended'|'cancelled'|'refunded', refund_on: string|null}>
     */
    private function states(Order $order): array
    {
        $states = [];
        $days = max(1, (int) config('billing.fair_delivery.wait_days', 30));
        $promotions = ListingPromotion::query()->whereIn('order_item_id', $order->items->pluck('id'))->orderBy('id')->get(['order_item_id', 'status', 'waiting_since']);
        foreach ($promotions as $promotion) {
            $state = match ($promotion->status) {
                ListingPromotion::SCHEDULED => 'scheduled',
                ListingPromotion::ACTIVE => 'active',
                ListingPromotion::WAITING => 'waiting',
                ListingPromotion::ENDED => 'ended',
                ListingPromotion::REFUNDED => 'refunded',
                default => 'cancelled',
            };
            $states[$promotion->order_item_id] = [
                'state' => $state,
                'refund_on' => $state === 'waiting' ? $promotion->waiting_since?->addDays($days)->toIso8601ZuluString() : null,
            ];
        }

        return $states;
    }

    /** The code the order was bought with, as the member typed it; null without one. */
    private function promoCode(Order $order): ?string
    {
        $code = $order->promo_code_id === null ? null : PromoCode::query()->whereKey($order->promo_code_id)->value('code');

        return is_string($code) ? $code : null;
    }

    /**
     * @param  iterable<Order>  $orders
     * @return list<array{id: string, status: 'pending'|'paid'|'failed'|'cancelled'|'refunded', offer: string|null, promo_code: string|null, subtotal_minor: int, discount_minor: int, total_minor: int, currency: string, created_at: string, paid_at: string|null, cancelled_at: string|null, items: list<array{product: string, name: string, ad: array{id: string, title: string}|null, starts_at: string|null, ends_at: string|null, state: 'scheduled'|'active'|'waiting'|'ended'|'cancelled'|'refunded'|null, refund_on: string|null}>, can_pay: bool, bank_transfer: array{bank: string, branch: string, account_name: string, account_number: string, reference: string, amount_minor: int, currency: string, pay_until: string, confirm_days: int}|null, refunded_minor: int, invoice: array{number: string, issued_at: string}|null, credit_notes: list<array{number: string, issued_at: string}>}>
     */
    public function list(iterable $orders): array
    {
        $views = [];
        foreach ($orders as $order) {
            $views[] = $this->of($order);
        }

        return $views;
    }
}
