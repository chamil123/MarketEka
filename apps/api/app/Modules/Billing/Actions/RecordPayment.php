<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\GatewayPayment;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use App\Shared\Monitoring\Alerts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records what a gateway reported, after its signature was checked (K-6-02, K-6-03). Once per
 * gateway reference: a repeated callback changes nothing. A confirmed payment of the order's exact
 * amount and currency pays it and delivers it. Anything else is kept and staff are alerted: a
 * different amount delivers nothing; a second payment for a paid order goes to the ledger and
 * waits for a refund (K-6-11). A failed or cancelled attempt is kept too; the order waits for
 * another try until it expires (`billing.pending_minutes`).
 */
final readonly class RecordPayment
{
    public function __construct(
        private Settle $settle,
        private Ledger $ledger,
        private Alerts $alerts,
    ) {}

    public function record(string $gateway, GatewayPayment $reported): ?Payment
    {
        $order = Order::query()->where('public_id', $reported->orderPublicId)->first();
        if ($order === null) {
            $this->alerts->raise('billing_unknown_order', 'A gateway reported a payment for an order we do not have', [
                'gateway' => $gateway, 'reference' => $reported->reference,
            ]);

            return null;
        }

        $alert = null;
        $payment = DB::transaction(function () use ($gateway, $reported, $order, &$alert): Payment {
            $existing = Payment::query()->where('gateway', $gateway)->where('gateway_reference', $reported->reference)->first();
            if ($existing !== null) {
                return $existing;
            }
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $matches = $reported->amountMinor === $locked->total_minor && strtoupper($reported->currency) === $locked->currency;
            $status = ! $reported->paid() ? Payment::FAILED : ($matches ? Payment::CONFIRMED : Payment::MISMATCH);
            $payment = Payment::query()->create([
                'order_id' => $locked->id,
                'gateway' => $gateway,
                'gateway_reference' => $reported->reference,
                'method' => $reported->method,
                'amount_minor' => $reported->amountMinor,
                'currency' => strtoupper($reported->currency),
                'status' => $status,
                'raw_callback' => $reported->raw,
                'confirmed_at' => $status === Payment::CONFIRMED ? CarbonImmutable::now() : null,
            ]);

            if ($status === Payment::MISMATCH) {
                $alert = ['billing_payment_mismatch', 'A payment did not match its order: nothing was delivered'];
            } elseif ($status === Payment::CONFIRMED && in_array($locked->status, [OrderStatus::Pending, OrderStatus::Cancelled], true)) {
                // An order that expired while its buyer was paying is still delivered [A].
                $this->settle->paid($locked, $payment, revive: true);
            } elseif ($status === Payment::CONFIRMED) {
                $this->ledger->received($locked, $payment);
                $alert = ['billing_paid_twice', 'An order was paid for twice: the second payment needs a refund'];
            }

            return $payment;
        });

        if ($alert !== null) {
            $this->alerts->raise($alert[0], $alert[1], ['order' => $order->public_id, 'gateway' => $gateway, 'reference' => $reported->reference]);
        }

        return $payment;
    }
}
