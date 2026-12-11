"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useRef, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { TextField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import { fill } from "@/i18n/fill";
import { formatDate, formatPrice } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import type { PlanOffer, PromoQuote } from "@/lib/api/orders";
import { goToGateway, orderKey } from "@/lib/checkout/gateway";
import type { BoostCheckoutText } from "./BoostCheckout";

type Quoted = PromoQuote & { product: string };

/**
 * Buying a plan for the member's verified business (K-6-09; K-6-10 for codes). The member chooses
 * (nothing is chosen for them), sees when it starts (when the plans booked run out, or now), the
 * price and what a code takes off, and only then pays on the gateway's own page. The order's key
 * is made on this device for each choice, so a second tap never buys twice. A plan is a prepaid
 * period: it never renews by itself (MR3).
 */
export function PlanCheckout({ locale, offer, now, t }: { locale: Locale; offer: PlanOffer; now: number; t: BoostCheckoutText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const keys = useRef(new Map<string, string>());
  const [product, setProduct] = useState<string | null>(null);
  const [code, setCode] = useState("");
  const [quote, setQuote] = useState<Quoted | null>(null);
  const [codeError, setCodeError] = useState<string | null>(null);
  const [checking, setChecking] = useState(false);
  const [busy, setBusy] = useState(false);
  const [leaving, setLeaving] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const p = t.plan;

  const plan = offer.plans.find((choice) => choice.product === product) ?? null;
  const quoted = quote && plan && quote.product === plan.product && quote.code.toUpperCase() === code.trim().toUpperCase() ? quote : null;
  const totals = plan
    ? quoted
      ? { subtotal: quoted.subtotal_minor, discount: quoted.discount_minor, total: quoted.total_minor, currency: quoted.currency }
      : { subtotal: plan.price.amount_minor, discount: 0, total: plan.price.amount_minor, currency: plan.price.currency }
    : null;
  const closed = totals !== null && totals.total > 0 && !offer.payments_open;
  const later = new Date(offer.starts_at).getTime() > now + 60_000;
  const money = (amount: number, currency: string) => formatPrice(amount, locale, currency);

  async function check(): Promise<Quoted | null> {
    if (!plan || code.trim() === "") return null;
    setChecking(true);
    setCodeError(null);
    try {
      const { data, error } = await api.POST("/me/plan/quote", { body: { product: plan.product, promo_code: code.trim() } });
      if (data) {
        const next = { ...data.data, product: plan.product };
        setQuote(next);
        setChecking(false);
        return next;
      }
      setQuote(null);
      setCodeError(isApiError(error) ? error.error.message : t.unknown);
    } catch {
      setCodeError(t.network);
    }
    setChecking(false);
    return null;
  }

  async function buy() {
    if (!plan || !totals) return;
    // A code typed but not checked: check it first, so the member sees the price before paying.
    if (offer.promo_codes && code.trim() !== "" && !quoted) {
      await check();
      return;
    }
    const promo = offer.promo_codes && quoted ? quoted.code : null;
    const choice = `${plan.product}|${promo ?? ""}`;
    const key = keys.current.get(choice) ?? orderKey();
    keys.current.set(choice, key);

    setBusy(true);
    setProblem(null);
    try {
      const { data, error } = await api.POST("/me/plan/orders", { body: { product: plan.product, promo_code: promo, key } });
      if (data) {
        const { order, checkout } = data.data;
        if (checkout) {
          setLeaving(true);
          if (goToGateway(checkout)) return;
          setLeaving(false);
          setProblem(t.gatewayFailed);
          setBusy(false);
          return;
        }
        router.push(localePath(locale, `/account/orders/${order.id}`));
        return;
      }
      setProblem(isApiError(error) ? error.error.message : t.unknown);
    } catch {
      setProblem(t.network);
    }
    setBusy(false);
  }

  if (offer.plans.length === 0) return <p>{p.none}</p>;

  return (
    <div className="space-y-5">
      <p className="text-sm">{later ? fill(p.starts, { date: formatDate(offer.starts_at, locale) }) : p.startsNow}</p>
      <fieldset className="space-y-2">
        <legend className="mb-1 font-semibold">{p.choose}</legend>
        {offer.plans.map((choice) => {
          const id = `plan-${choice.product}`;

          return (
            <label key={choice.product} htmlFor={id} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-xl border border-line p-3">
              <input
                id={id}
                type="radio"
                name="plan"
                value={choice.product}
                checked={product === choice.product}
                disabled={busy}
                onChange={() => {
                  setProduct(choice.product);
                  setProblem(null);
                }}
                className="mt-1 size-5 shrink-0 accent-primary"
              />
              <span className="min-w-0 flex-1 space-y-0.5">
                <span className="flex flex-wrap items-baseline justify-between gap-x-3">
                  <span className="font-semibold">{choice.name}</span>
                  <span className="font-bold">{money(choice.price.amount_minor, choice.price.currency)}</span>
                </span>
                <span className="block text-sm text-muted">{choice.description}</span>
                <span className="block text-sm">{fill(p.days, { days: choice.days })}</span>
              </span>
            </label>
          );
        })}
      </fieldset>

      {offer.promo_codes && plan ? (
        <div className="space-y-2">
          <TextField
            id="plan-code"
            label={t.promo}
            hint={quoted ? fill(t.promoApplied, { code: quoted.code, amount: money(quoted.discount_minor, quoted.currency) }) : t.promoHint}
            error={codeError ?? undefined}
            value={code}
            autoComplete="off"
            autoCapitalize="characters"
            spellCheck={false}
            maxLength={40}
            disabled={busy}
            onChange={(event) => {
              setCode(event.currentTarget.value);
              setCodeError(null);
            }}
          />
          <Button variant="secondary" size="sm" busy={checking} disabled={code.trim() === "" || busy} onClick={() => void check()}>
            {checking ? t.checking : t.check}
          </Button>
        </div>
      ) : null}

      {totals ? (
        <dl className="space-y-1 rounded-xl bg-surface p-4">
          <div className="flex justify-between gap-3">
            <dt>{t.subtotal}</dt>
            <dd>{money(totals.subtotal, totals.currency)}</dd>
          </div>
          {totals.discount > 0 ? (
            <div className="flex justify-between gap-3">
              <dt>{t.discount}</dt>
              <dd>−{money(totals.discount, totals.currency)}</dd>
            </div>
          ) : null}
          <div className="flex justify-between gap-3 text-lg font-bold">
            <dt>{t.total}</dt>
            <dd>{totals.total === 0 ? t.free : money(totals.total, totals.currency)}</dd>
          </div>
        </dl>
      ) : null}

      {closed ? (
        <Banner tone="caution" role="status">
          {p.paymentsClosed}
        </Banner>
      ) : null}
      {problem ? (
        <Banner tone="danger" role="alert">
          {problem}
        </Banner>
      ) : null}
      {leaving ? (
        <Banner tone="info" role="status">
          {t.leaving}
        </Banner>
      ) : null}

      <Button size="lg" block busy={busy} disabled={!totals || closed || checking} onClick={() => void buy()}>
        {busy ? t.working : !totals ? p.choose : totals.total > 0 ? fill(t.pay, { amount: money(totals.total, totals.currency) }) : p.getFree}
      </Button>
      <p className="text-sm text-muted">{p.once}</p>
      <p className="text-sm text-muted">{t.gatewayNote}</p>
      <p className="text-sm">
        <Link href={localePath(locale, "/help/payments")} className="inline-flex min-h-11 items-center text-primary underline">
          {t.refunds}
        </Link>
      </p>
    </div>
  );
}
