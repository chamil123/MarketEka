<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\LedgerAccount;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use Carbon\CarbonImmutable;

/**
 * Writes money events to the ledger (K-6-02): every event balances, debits equal credits. An order
 * that cost nothing writes nothing: no money moved.
 */
final class Ledger
{
    /** Money a gateway confirmed for an order: held by the gateway, earned by us, with its tax. */
    public function received(Order $order, Payment $payment): void
    {
        $at = $payment->confirmed_at ?? CarbonImmutable::now();
        $tax = min($order->tax_minor, $payment->amount_minor);
        $this->write($order, $payment, LedgerAccount::Gateway, LedgerEntry::DEBIT, $payment->amount_minor, $payment->currency, $at);
        $this->write($order, $payment, LedgerAccount::Revenue, LedgerEntry::CREDIT, $payment->amount_minor - $tax, $payment->currency, $at);
        $this->write($order, $payment, LedgerAccount::Tax, LedgerEntry::CREDIT, $tax, $payment->currency, $at);
    }

    /**
     * A payment given back (K-6-11): what `received` wrote, the other way round. The tax is taken
     * back in the same share as it was collected.
     */
    public function refunded(Order $order, Payment $payment, int $amountMinor, CarbonImmutable $at): void
    {
        $tax = $payment->amount_minor > 0 ? intdiv(min($order->tax_minor, $payment->amount_minor) * $amountMinor, $payment->amount_minor) : 0;
        $this->write($order, $payment, LedgerAccount::Revenue, LedgerEntry::DEBIT, $amountMinor - $tax, $payment->currency, $at);
        $this->write($order, $payment, LedgerAccount::Tax, LedgerEntry::DEBIT, $tax, $payment->currency, $at);
        $this->write($order, $payment, LedgerAccount::Gateway, LedgerEntry::CREDIT, $amountMinor, $payment->currency, $at);
    }

    /** What the gateway kept of a payment, as its records show it (K-6-04). */
    public function fee(Order $order, Payment $payment, int $feeMinor, CarbonImmutable $at): void
    {
        $this->write($order, $payment, LedgerAccount::GatewayFee, LedgerEntry::DEBIT, $feeMinor, $payment->currency, $at);
        $this->write($order, $payment, LedgerAccount::Gateway, LedgerEntry::CREDIT, $feeMinor, $payment->currency, $at);
    }

    private function write(Order $order, Payment $payment, LedgerAccount $account, string $direction, int $amount, string $currency, CarbonImmutable $at): void
    {
        if ($amount <= 0) {
            return;
        }
        LedgerEntry::query()->create([
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'account' => $account,
            'direction' => $direction,
            'amount_minor' => $amount,
            'currency' => $currency,
            'occurred_at' => $at,
        ]);
    }
}
