<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\OrderItem;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Refund;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Members;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Invoices and credit notes (K-6-05; 11 §10). An order money paid for gets one invoice; a refund of
 * that payment gets a credit note naming it. Numbers run without gaps per market, series and year
 * ("INV-2026-000001", "CN-2026-000001"): the counter is taken under a lock in the caller's
 * transaction, so a payment that rolls back takes no number. Lines keep the product's code and its
 * English name as issued; the website shows the name in the reader's language. Tax lines follow
 * `billing.tax` (off until Q26 is answered).
 */
final readonly class Invoices
{
    public function __construct(
        private Markets $markets,
        private Members $members,
        private Businesses $businesses,
    ) {}

    /** The order's invoice, issued once. Call inside the payment's transaction. */
    public function issue(Order $order, Payment $payment): Invoice
    {
        $existing = Invoice::query()->where('order_id', $order->id)->where('kind', Invoice::INVOICE)->first();
        if ($existing !== null) {
            return $existing;
        }
        $lines = $order->items()->with('product')->get()->map(static fn (OrderItem $item): array => [
            'product' => $item->product->code,
            'name' => trans("billing::products.{$item->product->code}.name", [], 'en'),
            'quantity' => $item->quantity,
            'unit_price_minor' => $item->unit_price_minor,
            'amount_minor' => $item->unit_price_minor * $item->quantity,
            'starts_at' => $item->starts_at?->toIso8601ZuluString(),
            'ends_at' => $item->ends_at?->toIso8601ZuluString(),
        ])->values()->all();

        return $this->write($order, $payment->id, Invoice::INVOICE, null, $lines, $this->buyerOf($order), $this->taxLines($order));
    }

    /**
     * A credit note for a refund of the invoiced payment, one per refund; none for a payment that
     * was never invoiced (a second payment for a paid order). A whole refund repeats the invoice's
     * lines; a part (K-6-11, K-6-08) is one line for the amount given back, naming what it was for.
     * Call inside the refund's transaction.
     */
    public function creditNote(Refund $refund): ?Invoice
    {
        $invoice = Invoice::query()->where('order_id', $refund->order_id)->where('kind', Invoice::INVOICE)->first();
        if ($invoice === null || $invoice->payment_id !== $refund->payment_id) {
            return null;
        }
        $existing = Invoice::query()->where('refund_id', $refund->id)->first();
        if ($existing !== null) {
            return $existing;
        }
        $order = Order::query()->findOrFail($refund->order_id);

        if ($refund->amount_minor >= $invoice->total_minor) {
            return $this->write($order, $refund->payment_id, Invoice::CREDIT_NOTE, $invoice->id, $invoice->lines, $invoice->buyer_name, $invoice->tax_lines, [
                'subtotal' => $invoice->subtotal_minor, 'discount' => $invoice->discount_minor, 'tax' => $invoice->tax_minor, 'total' => $invoice->total_minor,
            ], $refund->id);
        }

        $first = $invoice->lines[0] ?? ['product' => 'refund', 'name' => 'Refund', 'starts_at' => null, 'ends_at' => null];
        $line = [
            'product' => $first['product'],
            'name' => $first['name'].' (part refunded)',
            'quantity' => 1,
            'unit_price_minor' => $refund->amount_minor,
            'amount_minor' => $refund->amount_minor,
            'starts_at' => $first['starts_at'],
            'ends_at' => $first['ends_at'],
        ];

        return $this->write($order, $refund->payment_id, Invoice::CREDIT_NOTE, $invoice->id, [$line], $invoice->buyer_name, [], [
            'subtotal' => $refund->amount_minor, 'discount' => 0, 'tax' => 0, 'total' => $refund->amount_minor,
        ], $refund->id);
    }

    /**
     * @param  list<array{product: string, name: string, quantity: int, unit_price_minor: int, amount_minor: int, starts_at: string|null, ends_at: string|null}>  $lines
     * @param  list<array{name: string, rate_percent: int|float, amount_minor: int}>  $taxLines
     * @param  array{subtotal: int, discount: int, tax: int, total: int}|null  $totals  the order's when null
     */
    private function write(Order $order, ?int $paymentId, string $kind, ?int $correctsId, array $lines, string $buyer, array $taxLines, ?array $totals = null, ?int $refundId = null): Invoice
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('An invoice number is taken inside the transaction that pays or refunds.');
        }
        $now = CarbonImmutable::now();
        $year = CarbonImmutable::now($this->markets->default()->timezone)->year;
        $sequence = $this->next($order->market_id, $kind, $year);
        $prefix = $kind === Invoice::CREDIT_NOTE ? (string) config('billing.invoices.credit_note_prefix', 'CN') : (string) config('billing.invoices.prefix', 'INV');
        $totals ??= ['subtotal' => $order->subtotal_minor, 'discount' => $order->discount_minor, 'tax' => $order->tax_minor, 'total' => $order->total_minor];

        return Invoice::query()->create([
            'market_id' => $order->market_id,
            'order_id' => $order->id,
            'payment_id' => $paymentId,
            'kind' => $kind,
            'corrects_id' => $correctsId,
            'refund_id' => $refundId,
            'number' => sprintf('%s-%d-%06d', $prefix, $year, $sequence),
            'year' => $year,
            'sequence' => $sequence,
            'issued_at' => $now,
            'buyer_name' => mb_substr($buyer, 0, 160),
            'buyer_tax_no' => null,
            'lines' => $lines,
            'tax_lines' => $taxLines,
            'subtotal_minor' => $totals['subtotal'],
            'discount_minor' => $totals['discount'],
            'tax_minor' => $totals['tax'],
            'total_minor' => $totals['total'],
            'currency' => $order->currency,
        ]);
    }

    /** The next number of a series, under a lock held until the caller's transaction ends. */
    private function next(int $marketId, string $series, int $year): int
    {
        $key = ['market_id' => $marketId, 'series' => $series, 'year' => $year];
        DB::table('invoice_numbers')->insertOrIgnore([...$key, 'last' => 0]);
        $last = (int) DB::table('invoice_numbers')->where($key)->lockForUpdate()->value('last');
        DB::table('invoice_numbers')->where($key)->update(['last' => $last + 1]);

        return $last + 1;
    }

    /** The business that bought a plan, else the member's name, else a plain description. */
    private function buyerOf(Order $order): string
    {
        $business = $order->business_id !== null ? $this->businesses->find($order->business_id) : null;
        if ($business !== null) {
            return $business->name;
        }
        $name = $this->members->find($order->user_id)?->displayName;

        return $name !== null && $name !== '' ? $name : 'Marketeka member';
    }

    /** @return list<array{name: string, rate_percent: int|float, amount_minor: int}> */
    private function taxLines(Order $order): array
    {
        if (! (bool) config('billing.tax.enabled', false) || $order->tax_minor === 0) {
            return [];
        }

        return [['name' => (string) config('billing.tax.name', 'VAT'), 'rate_percent' => (float) config('billing.tax.rate_percent', 0), 'amount_minor' => $order->tax_minor]];
    }
}
