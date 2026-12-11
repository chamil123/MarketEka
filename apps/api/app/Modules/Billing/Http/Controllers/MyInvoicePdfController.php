<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\InvoicePdf;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Order;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** One of the member's invoices or credit notes as a PDF file (K-6-05), in the request's language. */
final readonly class MyInvoicePdfController
{
    public function __construct(private InvoicePdf $pdf) {}

    /**
     * The file, to download (`application/pdf`).
     *
     * @throws ApiException not_found (404)
     */
    public function __invoke(Request $request, string $number): Response
    {
        $invoice = Invoice::query()->where('number', $number)->first();
        $order = $invoice === null ? null : Order::query()->find($invoice->order_id);
        if ($invoice === null || $order === null || $order->user_id !== (int) $request->user()?->getAuthIdentifier()) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return response($this->pdf->render($invoice, $order, Locale::current()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$invoice->number.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
