<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Events\OrderPaid;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Marks a pending order paid and delivers it (K-6-02), once: a second call does nothing. With the
 * payment that paid it, the money goes to the ledger and an invoice is issued; an order that cost
 * nothing writes neither. `revive`: an order that expired unpaid, paid after all (K-6-03).
 */
final readonly class Settle
{
    public function __construct(
        private Ledger $ledger,
        private Fulfilment $fulfilment,
        private Invoices $invoices,
    ) {}

    public function paid(Order $order, ?Payment $payment = null, bool $revive = false): bool
    {
        return DB::transaction(function () use ($order, $payment, $revive): bool {
            $locked = Order::query()->lockForUpdate()->find($order->id);
            $open = $locked?->status === OrderStatus::Pending || ($revive && $locked?->status === OrderStatus::Cancelled);
            if ($locked === null || ! $open) {
                return false;
            }
            $locked->update(['status' => OrderStatus::Paid, 'paid_at' => CarbonImmutable::now(), 'cancelled_at' => null]);
            if ($payment !== null) {
                $this->ledger->received($locked, $payment);
                // Money moved: an invoice with the next number, in the same transaction (K-6-05).
                $this->invoices->issue($locked, $payment);
            }
            $this->fulfilment->deliver($locked);
            event(new OrderPaid($locked->id, $locked->public_id, $locked->user_id, $locked->total_minor));

            return true;
        });
    }
}
