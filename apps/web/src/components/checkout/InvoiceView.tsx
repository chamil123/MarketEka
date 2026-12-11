import Link from "next/link";
import { Card } from "@/components/ui/Card";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate, formatDateTime, formatPrice } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import type { MemberInvoice } from "@/lib/api/orders";
import { PrintButton } from "./PrintButton";

type Text = Dictionary["checkout"];

/**
 * An invoice or credit note of the member's (K-6-05), as issued: its number, the seller (Marketeka)
 * and the buyer, each line, the discount, any tax and the total, and how it was paid. Laid out to
 * print on one page; the product names are in the page's language, the amounts never change.
 */
export function InvoiceView({ locale, invoice, t }: { locale: Locale; invoice: MemberInvoice; t: Text }) {
  const i = t.invoice;
  const money = (amount: number) => formatPrice(amount, locale, invoice.currency, true);
  const credit = invoice.kind === "credit_note";

  return (
    <Card className="space-y-5 print:border-0 print:shadow-none">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="space-y-1">
          <h1 className="text-2xl font-bold">{fill(credit ? i.creditTitle : i.title, { number: invoice.number })}</h1>
          <p className="text-sm text-muted">{fill(i.issued, { date: formatDate(invoice.issued_at, locale) })}</p>
          {credit && invoice.corrects ? <p className="text-sm">{fill(i.corrects, { number: invoice.corrects })}</p> : null}
          <p className="text-sm text-muted">{fill(t.order.number, { id: invoice.order })}</p>
        </div>
        <div className="flex flex-wrap items-center gap-3 print:hidden">
          <PrintButton label={i.print} />
          {/* A plain link: the file comes from the website's own route, with the member's session (K-6-05). */}
          <a href={localePath(locale, `/account/invoices/${invoice.number}/pdf`)} download className="inline-flex min-h-11 items-center text-primary underline">
            {i.pdf}
          </a>
        </div>
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <div className="space-y-0.5">
          <h2 className="text-sm font-semibold text-muted">{i.seller}</h2>
          <p className="font-semibold">{invoice.seller.name}</p>
          {invoice.seller.address ? <p className="whitespace-pre-line text-sm">{invoice.seller.address}</p> : null}
          {invoice.seller.tax_no ? <p className="text-sm">{fill(i.taxNo, { number: invoice.seller.tax_no })}</p> : null}
        </div>
        <div className="space-y-0.5">
          <h2 className="text-sm font-semibold text-muted">{i.buyer}</h2>
          <p className="font-semibold">{invoice.buyer.name}</p>
          {invoice.buyer.tax_no ? <p className="text-sm">{fill(i.taxNo, { number: invoice.buyer.tax_no })}</p> : null}
        </div>
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-line">
              <th scope="col" className="py-2 pr-3 font-semibold">
                {i.item}
              </th>
              <th scope="col" className="py-2 pr-3 text-right font-semibold">
                {i.quantity}
              </th>
              <th scope="col" className="py-2 pr-3 text-right font-semibold">
                {i.unitPrice}
              </th>
              <th scope="col" className="py-2 text-right font-semibold">
                {i.amount}
              </th>
            </tr>
          </thead>
          <tbody>
            {invoice.lines.map((line, index) => (
              <tr key={`${line.product}-${index}`} className="border-b border-line align-top">
                <td className="py-2 pr-3">
                  <span className="block">{line.name}</span>
                  {line.starts_at && line.ends_at ? (
                    <span className="block text-muted">{fill(t.order.runs, { starts: formatDateTime(line.starts_at, locale), ends: formatDateTime(line.ends_at, locale) })}</span>
                  ) : null}
                </td>
                <td className="py-2 pr-3 text-right">{line.quantity}</td>
                <td className="py-2 pr-3 text-right">{money(line.unit_price_minor)}</td>
                <td className="py-2 text-right">{money(line.amount_minor)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <dl className="ml-auto max-w-xs space-y-1">
        <div className="flex justify-between gap-3">
          <dt>{t.subtotal}</dt>
          <dd>{money(invoice.subtotal_minor)}</dd>
        </div>
        {invoice.discount_minor > 0 ? (
          <div className="flex justify-between gap-3">
            <dt>{t.discount}</dt>
            <dd>−{money(invoice.discount_minor)}</dd>
          </div>
        ) : null}
        {invoice.tax_lines.map((tax) => (
          <div key={tax.name} className="flex justify-between gap-3">
            <dt>{fill(i.tax, { name: tax.name, rate: tax.rate_percent })}</dt>
            <dd>{money(tax.amount_minor)}</dd>
          </div>
        ))}
        <div className="flex justify-between gap-3 border-t border-line pt-1 font-bold">
          <dt>{i.total}</dt>
          <dd>{money(invoice.total_minor)}</dd>
        </div>
      </dl>

      {invoice.paid_with ? <p className="text-sm">{fill(i.paidWith, { method: invoice.paid_with })}</p> : null}
      <p className="text-sm text-muted">{i.note}</p>
      <Link href={localePath(locale, `/account/orders/${invoice.order}`)} className="inline-flex min-h-11 items-center text-primary underline print:hidden">
        {i.backToOrder}
      </Link>
    </Card>
  );
}
