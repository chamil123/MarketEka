import Link from "next/link";
import { RefreshWhileOpen } from "@/components/chat/ChatLive";
import { Badge, type BadgeTone } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { Card } from "@/components/ui/Card";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate, formatDateTime, formatPrice } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import type { MemberOrder } from "@/lib/api/orders";
import { PayNow } from "./PayNow";

type Text = Dictionary["checkout"] & { network: string; unknown: string };

const TONES: Record<MemberOrder["status"], BadgeTone> = { pending: "caution", paid: "paid", failed: "danger", cancelled: "neutral", refunded: "neutral" };

/** How an order came about, when not at the price: a code, a free boost, the launch offer, staff. */
function offerOf(order: MemberOrder, t: Text): string | null {
  if (order.offer === null) return null;
  if (order.offer === "promo_code") return fill(t.order.offers.promo_code, { code: order.promo_code ?? "" });

  return t.order.offers[order.offer];
}

/** An order's status as a badge, the same on the list and the order's page. */
export function OrderStatus({ order, t }: { order: Pick<MemberOrder, "status">; t: Text }) {
  return <Badge tone={TONES[order.status]}>{t.order.statuses[order.status]}</Badge>;
}

/**
 * One of the member's orders (K-6-07): what was bought, for which ad, when it runs, what it cost
 * and how. While it waits for the gateway's word the page draws itself again every few seconds;
 * the member can pay again after leaving the gateway's page. The invoice (K-6-05) and the credit
 * notes (one per refund, whole or part) open as printable pages. A boost waiting for its ad to be
 * live again, or given back because it could not run as sold (K-6-08), says so. An order that waits
 * for a bank transfer (K-6-13) shows Marketeka's account, the reference to write and the last day.
 */
export function OrderView({ locale, order, left, t }: { locale: Locale; order: MemberOrder; left: boolean; t: Text }) {
  const money = (amount: number) => formatPrice(amount, locale, order.currency);
  const offer = offerOf(order, t);
  const bank = order.status === "pending" ? order.bank_transfer : null;

  return (
    <div className="space-y-4">
      <Card className="space-y-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <p className="text-sm text-muted">{fill(t.order.number, { id: order.id })}</p>
          <OrderStatus order={order} t={t} />
        </div>
        <p className="text-sm text-muted">{fill(t.order.placed, { date: formatDateTime(order.created_at, locale) })}</p>

        {order.status === "pending" && left && !bank ? (
          <Banner tone="caution" role="status">
            {t.order.left}
          </Banner>
        ) : null}
        {order.status === "pending" && !left && !bank ? (
          <Banner tone="info" role="status">
            {t.order.waiting}
          </Banner>
        ) : null}
        {/* A bank transfer takes days: nothing to poll for. */}
        {order.status === "pending" && !bank ? <RefreshWhileOpen every={5000} /> : null}
        {bank ? (
          <section aria-labelledby="bank-transfer-title" className="space-y-2 rounded-xl border border-line p-4">
            <h2 id="bank-transfer-title" className="font-semibold">
              {t.bank.title}
            </h2>
            <p className="text-sm">{fill(t.bank.steps, { amount: formatPrice(bank.amount_minor, locale, bank.currency), days: bank.confirm_days })}</p>
            <dl className="space-y-1 text-sm">
              {(
                [
                  [t.bank.bank, bank.bank],
                  [t.bank.branch, bank.branch],
                  [t.bank.accountName, bank.account_name],
                  [t.bank.accountNumber, bank.account_number],
                  [t.bank.amount, formatPrice(bank.amount_minor, locale, bank.currency)],
                  [t.bank.reference, bank.reference],
                ] as const
              ).map(([label, value]) => (
                <div key={label} className="flex flex-wrap justify-between gap-x-3">
                  <dt className="text-muted">{label}</dt>
                  <dd className="font-semibold select-all">{value}</dd>
                </div>
              ))}
            </dl>
            <p className="text-sm">{fill(t.bank.until, { date: formatDate(bank.pay_until, locale) })}</p>
            <p className="text-sm text-muted">{t.bank.safety}</p>
          </section>
        ) : null}
        {order.status === "cancelled" ? <Banner tone="caution">{t.order.cancelled}</Banner> : null}
        {order.status === "paid" && order.paid_at ? <Banner tone="success">{fill(t.order.paid, { date: formatDateTime(order.paid_at, locale) })}</Banner> : null}
        {order.status === "refunded" ? <Banner tone="info">{t.order.refunded}</Banner> : null}
        {order.status !== "refunded" && order.refunded_minor > 0 ? <Banner tone="info">{fill(t.order.partRefunded, { amount: money(order.refunded_minor) })}</Banner> : null}

        <h2 className="font-semibold">{t.order.items}</h2>
        <ul className="space-y-2">
          {order.items.map((item, index) => (
            <li key={`${item.product}-${index}`} className="space-y-0.5">
              <p className="font-semibold">{item.name}</p>
              {item.ad ? <p className="text-sm">{fill(t.order.ad, { title: item.ad.title })}</p> : null}
              {item.starts_at && item.ends_at ? (
                <p className="text-sm text-muted">{fill(t.order.runs, { starts: formatDateTime(item.starts_at, locale), ends: formatDateTime(item.ends_at, locale) })}</p>
              ) : item.starts_at ? (
                <p className="text-sm text-muted">{fill(t.order.from, { date: formatDateTime(item.starts_at, locale) })}</p>
              ) : null}
              {item.state === "waiting" && item.refund_on ? <p className="text-sm">{fill(t.order.boostWaiting, { date: formatDate(item.refund_on, locale) })}</p> : null}
              {item.state === "refunded" ? <p className="text-sm">{t.order.boostRefunded}</p> : null}
            </li>
          ))}
        </ul>

        <dl className="space-y-1 rounded-xl bg-surface p-4">
          <div className="flex justify-between gap-3">
            <dt>{t.subtotal}</dt>
            <dd>{money(order.subtotal_minor)}</dd>
          </div>
          {order.discount_minor > 0 ? (
            <div className="flex justify-between gap-3">
              <dt>{offer ?? t.discount}</dt>
              <dd>−{money(order.discount_minor)}</dd>
            </div>
          ) : null}
          <div className="flex justify-between gap-3 font-bold">
            <dt>{t.total}</dt>
            <dd>{order.total_minor === 0 ? t.free : money(order.total_minor)}</dd>
          </div>
        </dl>
        {offer && order.discount_minor === 0 ? <p className="text-sm text-muted">{offer}</p> : null}

        {order.invoice || order.credit_notes.length > 0 ? (
          <ul className="space-y-1">
            {order.invoice ? (
              <li>
                <Link href={localePath(locale, `/account/invoices/${order.invoice.number}`)} className="inline-flex min-h-11 items-center text-primary underline">
                  {fill(t.order.invoice, { number: order.invoice.number })}
                </Link>
                <span className="text-sm text-muted"> · {formatDate(order.invoice.issued_at, locale)}</span>
              </li>
            ) : null}
            {order.credit_notes.map((note) => (
              <li key={note.number}>
                <Link href={localePath(locale, `/account/invoices/${note.number}`)} className="inline-flex min-h-11 items-center text-primary underline">
                  {fill(t.order.creditNote, { number: note.number })}
                </Link>
                <span className="text-sm text-muted"> · {formatDate(note.issued_at, locale)}</span>
              </li>
            ))}
          </ul>
        ) : null}
      </Card>

      {order.can_pay ? <PayNow locale={locale} orderId={order.id} t={{ ...t.order, working: t.working, leaving: t.leaving, gatewayFailed: t.gatewayFailed, network: t.network, unknown: t.unknown }} /> : null}
      {order.can_pay ? <p className="text-sm text-muted">{t.gatewayNote}</p> : null}
    </div>
  );
}

/** The member's orders, the newest first: each with its status, what it was and its total. */
export function OrderList({ locale, orders, t }: { locale: Locale; orders: MemberOrder[]; t: Text }) {
  return (
    <ul className="space-y-3">
      {orders.map((order) => (
        <li key={order.id}>
          <Card className="space-y-1">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Link href={localePath(locale, `/account/orders/${order.id}`)} className="font-semibold text-primary underline">
                {order.items.map((item) => item.name).join(", ") || fill(t.order.number, { id: order.id })}
              </Link>
              <OrderStatus order={order} t={t} />
            </div>
            {order.items[0]?.ad ? <p className="text-sm">{fill(t.order.ad, { title: order.items[0].ad.title })}</p> : null}
            <p className="text-sm text-muted">
              {formatDate(order.created_at, locale)} · {order.total_minor === 0 ? t.free : formatPrice(order.total_minor, locale, order.currency)}
            </p>
          </Card>
        </li>
      ))}
    </ul>
  );
}
