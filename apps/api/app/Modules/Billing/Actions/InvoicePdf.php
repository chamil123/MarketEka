<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Gateways\BankTransfer;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use App\Modules\Catalogue\Contracts\Markets;
use App\Shared\I18n\Locale;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Time\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * An invoice or credit note as a PDF file (K-6-05), in the member's language: the same figures,
 * names and dates as issued, which never change, so the file is made when asked for and not kept
 * [A]. Sinhala and Tamil are shaped by mPDF's OpenType layout with the fonts it ships (Kaputa
 * Unicode, FreeSerif) [NV: read by a native speaker]; everything else is DejaVu Sans.
 */
final readonly class InvoicePdf
{
    public function __construct(private Markets $markets) {}

    public function render(Invoice $invoice, Order $order, Locale $locale): string
    {
        $temp = storage_path('framework/cache/mpdf');
        File::ensureDirectoryExists($temp);
        // FreeSerif's bold has no Tamil letters: Tamil is drawn in its regular weight, bold or not.
        $fonts = (new FontVariables)->getDefaults()['fontdata'];
        $fonts['freeserif']['B'] = 'FreeSerif.ttf';
        $fonts['freeserif']['BI'] = 'FreeSerifItalic.ttf';
        $pdf = new Mpdf([
            'fontdata' => $fonts,
            'mode' => 'utf-8',
            'format' => 'A4',
            'default_font' => 'dejavusans',
            'tempDir' => $temp,
            'margin_top' => 16,
            'margin_bottom' => 16,
        ]);
        $pdf->autoScriptToLang = true;
        $pdf->autoLangToFont = true;
        $pdf->SetTitle($invoice->number);
        $pdf->SetAuthor((string) config('billing.invoices.seller.name'));
        $pdf->SetCreator('Marketeka');
        $pdf->WriteHTML($this->html($invoice, $order, $locale));

        return $pdf->Output($invoice->number.'.pdf', Destination::STRING_RETURN);
    }

    /** The document, every value escaped: names come from members and staff. */
    private function html(Invoice $invoice, Order $order, Locale $locale): string
    {
        $t = static fn (string $key, array $replace = []): string => e(trans("billing::invoices.{$key}", $replace, $locale->value));
        $zone = $this->markets->default()->timezone;
        $money = static fn (int $minor): string => e(MoneyFormatter::format(Money::ofMinor($minor, $invoice->currency), $locale));
        $date = static fn (string|CarbonImmutable $at): string => e(LocalTime::date(CarbonImmutable::parse($at), $locale, $zone));
        $credit = $invoice->kind === Invoice::CREDIT_NOTE;
        $corrects = $invoice->corrects_id === null ? null : Invoice::query()->whereKey($invoice->corrects_id)->value('number');
        $method = $invoice->payment_id === null ? null : BankTransfer::methodName(Payment::query()->whereKey($invoice->payment_id)->value('method'));

        $seller = [(string) config('billing.invoices.seller.name'), (string) config('billing.invoices.seller.address')];
        $sellerTax = config('billing.invoices.seller.tax_no');

        $rows = '';
        foreach ($invoice->lines as $line) {
            $name = e((string) trans("billing::products.{$line['product']}.name", [], $locale->value));
            $runs = is_string($line['starts_at']) && is_string($line['ends_at']) && $line['starts_at'] !== $line['ends_at']
                ? '<br><span class="muted">'.$t('runs', ['from' => LocalTime::date(CarbonImmutable::parse($line['starts_at']), $locale, $zone), 'to' => LocalTime::date(CarbonImmutable::parse($line['ends_at']), $locale, $zone)]).'</span>'
                : '';
            $rows .= '<tr><td>'.$name.'<br><span class="muted">'.e($line['name']).'</span>'.$runs.'</td>'
                .'<td class="num">'.(int) $line['quantity'].'</td>'
                .'<td class="num">'.$money((int) $line['unit_price_minor']).'</td>'
                .'<td class="num">'.$money((int) $line['amount_minor']).'</td></tr>';
        }

        $totals = '<tr><td>'.$t('subtotal').'</td><td class="num">'.$money($invoice->subtotal_minor).'</td></tr>';
        if ($invoice->discount_minor > 0) {
            $totals .= '<tr><td>'.$t('discount').'</td><td class="num"><span style="font-family: dejavusans">−</span>'.$money($invoice->discount_minor).'</td></tr>';
        }
        foreach ($invoice->tax_lines as $tax) {
            $totals .= '<tr><td>'.$t('tax', ['name' => (string) $tax['name'], 'rate' => (string) $tax['rate_percent']]).'</td><td class="num">'.$money((int) $tax['amount_minor']).'</td></tr>';
        }
        $totals .= '<tr class="total"><td>'.$t('total').'</td><td class="num">'.$money($invoice->total_minor).'</td></tr>';

        return '<html><head><style>'
            .'body { font-size: 10pt; color: #111; } h1 { font-size: 18pt; margin: 0 0 4mm; } .muted { color: #555; font-size: 8.5pt; }'
            .'table { width: 100%; border-collapse: collapse; } th { text-align: left; border-bottom: 0.4mm solid #111; padding: 2mm 1mm; font-size: 9pt; }'
            .'td { padding: 2mm 1mm; border-bottom: 0.2mm solid #ccc; vertical-align: top; } .num { text-align: right; white-space: nowrap; }'
            .'.parties td { border: none; width: 50%; } .totals { width: 60%; margin-left: 40%; margin-top: 4mm; } .total td { font-weight: bold; border-bottom: 0.4mm solid #111; }'
            .'</style></head><body>'
            .'<h1>'.$t($credit ? 'credit_note' : 'invoice').'</h1>'
            .'<p>'.$t('number').': <b>'.e($invoice->number).'</b><br>'.$t('issued').': '.$date($invoice->issued_at).'<br>'.$t('order').': '.e($order->public_id)
            .($corrects === null ? '' : '<br>'.$t('corrects', ['number' => (string) $corrects]))
            .'</p>'
            .'<table class="parties"><tr><td><span class="muted">'.$t('seller').'</span><br><b>'.e($seller[0]).'</b>'
            .($seller[1] === '' ? '' : '<br>'.e($seller[1]))
            .($sellerTax === null ? '' : '<br>'.$t('tax_no', ['number' => (string) $sellerTax]))
            .'</td><td><span class="muted">'.$t('buyer').'</span><br><b>'.e($invoice->buyer_name).'</b>'
            .($invoice->buyer_tax_no === null ? '' : '<br>'.$t('tax_no', ['number' => $invoice->buyer_tax_no]))
            .'</td></tr></table>'
            .'<table style="margin-top: 6mm"><thead><tr><th>'.$t('item').'</th><th class="num">'.$t('quantity').'</th><th class="num">'.$t('unit_price').'</th><th class="num">'.$t('amount').'</th></tr></thead><tbody>'.$rows.'</tbody></table>'
            .'<table class="totals">'.$totals.'</table>'
            .(is_string($method) && $method !== '' ? '<p>'.$t('paid_with', ['method' => $method]).'</p>' : '')
            .'<p class="muted" style="margin-top: 10mm">'.$t('footer').'</p>'
            .'</body></html>';
    }
}
