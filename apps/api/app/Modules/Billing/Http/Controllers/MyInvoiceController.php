<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Gateways\BankTransfer;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use App\Shared\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One of the member's invoices or credit notes (K-6-05), as issued, for the website's printable
 * page. Product names are given in the request's language beside the English ones kept on it.
 */
final readonly class MyInvoiceController
{
    /** An invoice ("INV-2026-000001") or credit note ("CN-2026-000001") of the member's. */
    public function __invoke(Request $request, string $number): JsonResponse
    {
        $invoice = Invoice::query()->where('number', $number)->first();
        $order = $invoice === null ? null : Order::query()->find($invoice->order_id);
        if ($invoice === null || $order === null || $order->user_id !== (int) $request->user()?->getAuthIdentifier()) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        $corrects = $invoice->corrects_id === null ? null : Invoice::query()->whereKey($invoice->corrects_id)->value('number');
        $method = $invoice->payment_id === null ? null : Payment::query()->whereKey($invoice->payment_id)->value('method');

        return response()->json(['data' => [
            'number' => $invoice->number,
            // invoice, or credit_note (a refund's, naming the invoice it corrects).
            'kind' => $invoice->kind === Invoice::CREDIT_NOTE ? 'credit_note' : 'invoice',
            'corrects' => self::text($corrects),
            'order' => $order->public_id,
            'issued_at' => $invoice->issued_at->toIso8601ZuluString(),
            'seller' => [
                'name' => (string) config('billing.invoices.seller.name'),
                'address' => config('billing.invoices.seller.address') === null ? null : (string) config('billing.invoices.seller.address'),
                'tax_no' => config('billing.invoices.seller.tax_no') === null ? null : (string) config('billing.invoices.seller.tax_no'),
            ],
            'buyer' => ['name' => $invoice->buyer_name, 'tax_no' => $invoice->buyer_tax_no],
            'lines' => self::lines($invoice->lines),
            'tax_lines' => $invoice->tax_lines,
            'subtotal_minor' => $invoice->subtotal_minor,
            'discount_minor' => $invoice->discount_minor,
            'tax_minor' => $invoice->tax_minor,
            'total_minor' => $invoice->total_minor,
            'currency' => $invoice->currency,
            // How it was paid, as the gateway said ("VISA"); null when it did not say.
            'paid_with' => BankTransfer::methodName($method),
        ]]);
    }

    /**
     * The lines as issued, with each product's name in the request's language beside the one kept.
     *
     * @param  list<array{product: string, name: string, quantity: int, unit_price_minor: int, amount_minor: int, starts_at: string|null, ends_at: string|null}>  $lines
     * @return list<array{product: string, name: string, name_as_issued: string, quantity: int, unit_price_minor: int, amount_minor: int, starts_at: string|null, ends_at: string|null}>
     */
    private static function lines(array $lines): array
    {
        $shown = [];
        foreach ($lines as $line) {
            $shown[] = [
                'product' => (string) $line['product'],
                'name' => (string) trans("billing::products.{$line['product']}.name"),
                'name_as_issued' => (string) $line['name'],
                'quantity' => (int) $line['quantity'],
                'unit_price_minor' => (int) $line['unit_price_minor'],
                'amount_minor' => (int) $line['amount_minor'],
                'starts_at' => self::text($line['starts_at']),
                'ends_at' => self::text($line['ends_at']),
            ];
        }

        return $shown;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
