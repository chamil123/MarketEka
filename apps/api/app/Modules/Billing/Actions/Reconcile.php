<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\GatewayOutcome;
use App\Modules\Billing\Contracts\GatewayPayment;
use App\Modules\Billing\Contracts\GatewayUnavailable;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Gateways\Gateways;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Reconciliation;
use App\Shared\Monitoring\Alerts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The daily check of our payments against the gateway's records (K-6-04). For each paid-for order
 * of the last `billing.reconcile.days` days, it asks the gateway what it holds:
 *
 * - a payment the gateway received that we never heard of (a lost callback) is recorded now, which
 *   delivers the order;
 * - the gateway's fee is written to the ledger, once;
 * - a payment we hold that the gateway does not, an amount that differs, or a charge-back, is a
 *   problem staff are alerted to.
 *
 * Each run is kept (`billing_reconciliations`) and shown on the back office's Orders page.
 */
final readonly class Reconcile
{
    public function __construct(
        private Gateways $gateways,
        private RecordPayment $record,
        private Ledger $ledger,
        private Alerts $alerts,
    ) {}

    public function run(?CarbonImmutable $now = null): ?Reconciliation
    {
        $gateway = $this->gateways->current();
        if ($gateway === null) {
            return null;
        }
        $now ??= CarbonImmutable::now();
        $run = Reconciliation::query()->create([
            'gateway' => $gateway->code(),
            'from' => $now->subDays(max(1, (int) config('billing.reconcile.days', 3))),
            // The newest orders may still be in the buyer's hands.
            'to' => $now->subMinutes(15),
            'problems' => [],
            'status' => 'running',
            'started_at' => $now,
        ]);
        $checked = 0;
        $recovered = 0;
        $fees = 0;
        $problems = [];

        $orders = Order::query()
            ->where('total_minor', '>', 0)
            ->whereIn('status', [OrderStatus::Pending, OrderStatus::Cancelled, OrderStatus::Paid, OrderStatus::Refunded])
            ->whereBetween('created_at', [$run->from, $run->to])
            ->orderBy('id')
            ->limit(max(1, (int) config('billing.reconcile.max_orders', 2000)))
            ->get();

        foreach ($orders as $index => $order) {
            if ($index > 0) {
                // PayHere answers 20 calls in 10 seconds.
                usleep(max(0, (int) config('billing.reconcile.pause_ms', 600)) * 1000);
            }
            try {
                $records = $gateway->payments($order->public_id);
            } catch (GatewayUnavailable $e) {
                report($e);
                $run->update(['orders_checked' => $checked, 'recovered' => $recovered, 'fees' => $fees, 'problems' => $problems, 'status' => 'failed', 'finished_at' => CarbonImmutable::now()]);
                $this->alerts->raise('billing_reconcile_failed', 'The daily check against the payment gateway could not finish', ['gateway' => $gateway->code(), 'checked' => $checked]);

                return $run;
            }
            $checked++;
            /** @var array<string, Payment> $ours */
            $ours = Payment::query()->where('order_id', $order->id)->where('gateway', $gateway->code())->get()->keyBy('gateway_reference')->all();
            $theirs = [];

            foreach ($records as $record) {
                if ($record->outcome === GatewayOutcome::Chargeback) {
                    $problems[] = ['order' => $order->public_id, 'problem' => 'chargeback', 'reference' => $record->reference];

                    continue;
                }
                if (! $record->paid()) {
                    continue;
                }
                $theirs[$record->reference] = true;
                $payment = $ours[$record->reference] ?? null;
                if ($payment === null) {
                    $payment = $this->record->record($gateway->code(), $record);
                    $recovered++;
                    $problems[] = ['order' => $order->public_id, 'problem' => 'missing_callback', 'reference' => $record->reference];
                } elseif ($payment->amount_minor !== $record->amountMinor) {
                    $problems[] = ['order' => $order->public_id, 'problem' => 'amount_differs', 'reference' => $record->reference];
                }
                if ($payment !== null && $this->addFee($order, $payment, $record)) {
                    $fees++;
                }
            }
            foreach ($ours as $reference => $payment) {
                if ($payment->status === Payment::CONFIRMED && ! isset($theirs[$reference])) {
                    $problems[] = ['order' => $order->public_id, 'problem' => 'not_at_gateway', 'reference' => (string) $reference];
                }
            }
        }

        $run->update(['orders_checked' => $checked, 'recovered' => $recovered, 'fees' => $fees, 'problems' => $problems, 'status' => 'done', 'finished_at' => CarbonImmutable::now()]);
        if ($problems !== []) {
            $this->alerts->raise('billing_reconcile_problems', 'The daily check against the payment gateway found differences', ['gateway' => $gateway->code(), 'problems' => count($problems)]);
        }

        return $run;
    }

    /** The gateway's fee for a confirmed payment, written once. */
    private function addFee(Order $order, Payment $payment, GatewayPayment $record): bool
    {
        if ($payment->status !== Payment::CONFIRMED || $payment->fee_minor !== null || $record->feeMinor === null || $record->feeMinor <= 0) {
            return false;
        }

        return DB::transaction(function () use ($order, $payment, $record): bool {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($locked->fee_minor !== null) {
                return false;
            }
            $locked->update(['fee_minor' => $record->feeMinor]);
            $this->ledger->fee($order, $locked, (int) $record->feeMinor, CarbonImmutable::now());

            return true;
        });
    }
}
