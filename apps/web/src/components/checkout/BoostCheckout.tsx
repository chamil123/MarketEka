"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useRef, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { CheckboxField, TextField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDateTime, formatPrice } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import type { BoostChoice, BoostOffer, PromoQuote } from "@/lib/api/orders";
import { goToGateway, orderKey } from "@/lib/checkout/gateway";

export type BoostCheckoutText = Dictionary["checkout"] & { network: string; unknown: string };

type Quoted = PromoQuote & { product: string };

/** What the member would pay for a choice: the price, what comes off it, and the rest. */
export function totalsFor(boost: BoostChoice | null, useCredit: boolean, quote: Quoted | null): { subtotal: number; discount: number; total: number; currency: string } | null {
  if (!boost) return null;
  const currency = boost.price?.currency ?? "LKR";
  const price = boost.price?.amount_minor ?? null;
  if (useCredit) return { subtotal: price ?? 0, discount: price ?? 0, total: 0, currency };
  if (price === null) return null;
  if (quote && quote.product === boost.product) return { subtotal: quote.subtotal_minor, discount: quote.discount_minor, total: quote.total_minor, currency: quote.currency };

  return { subtotal: price, discount: 0, total: price, currency };
}

/**
 * Buying a boost for one of the member's live ads (K-6-07; K-6-10 for codes and free boosts). The
 * member chooses (nothing is chosen for them), sees the price and what a code or a free boost takes
 * off, and only then pays: on the gateway's own page, or at once when it costs nothing. The order's
 * key is made on this device for each choice, so a second tap never buys twice. Nothing renews by
 * itself (MR3).
 */
export function BoostCheckout({ locale, offer, now, t }: { locale: Locale; offer: BoostOffer; now: number; t: BoostCheckoutText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const keys = useRef(new Map<string, string>());
  const [product, setProduct] = useState<string | null>(null);
  const [useCredit, setUseCredit] = useState(false);
  const [code, setCode] = useState("");
  const [quote, setQuote] = useState<Quoted | null>(null);
  const [codeError, setCodeError] = useState<string | null>(null);
  const [checking, setChecking] = useState(false);
  const [busy, setBusy] = useState(false);
  const [leaving, setLeaving] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  const boost = offer.boosts.find((choice) => choice.product === product) ?? null;
  const credit = useCredit && boost !== null && boost.credits > 0;
  const codeShown = offer.promo_codes && boost !== null && boost.price !== null && !credit;
  const quoted = quote && boost && quote.product === boost.product && quote.code.toUpperCase() === code.trim().toUpperCase() ? quote : null;
  const totals = totalsFor(boost, credit, quoted);
  const closed = totals !== null && totals.total > 0 && !offer.payments_open;

  function choose(next: string) {
    setProduct(next);
    setUseCredit(false);
    setProblem(null);
  }

  async function check(): Promise<Quoted | null> {
    if (!boost || code.trim() === "") return null;
    setChecking(true);
    setCodeError(null);
    try {
      const { data, error } = await api.POST("/me/ads/{id}/boosts/quote", {
        params: { path: { id: offer.ad.id } },
        body: { product: boost.product, promo_code: code.trim() },
      });
      if (data) {
        const next = { ...data.data, product: boost.product };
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
    if (!boost || !totals) return;
    // A code typed but not checked: check it first, so the member sees the price before paying.
    if (codeShown && code.trim() !== "" && !quoted) {
      await check();
      return;
    }
    const promo = codeShown && quoted ? quoted.code : null;
    const choice = `${boost.product}|${credit ? "credit" : ""}|${promo ?? ""}`;
    const key = keys.current.get(choice) ?? orderKey();
    keys.current.set(choice, key);

    setBusy(true);
    setProblem(null);
    try {
      const { data, error } = await api.POST("/me/orders", { body: { ad: offer.ad.id, product: boost.product, promo_code: promo, use_credit: credit, key } });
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

  const money = (amount: number, currency: string) => formatPrice(amount, locale, currency);

  return (
    <div className="space-y-5">
      <fieldset className="space-y-2">
        <legend className="mb-1 font-semibold">{t.choose}</legend>
        {offer.boosts.map((choice) => {
          const id = `boost-${choice.product}`;
          const usable = choice.price !== null || choice.credits > 0;
          const later = new Date(choice.starts_at).getTime() > now + 60_000;

          return (
            <label key={choice.product} htmlFor={id} className={`flex min-h-11 items-start gap-3 rounded-xl border border-line p-3 ${usable ? "cursor-pointer" : "opacity-70"}`}>
              <input
                id={id}
                type="radio"
                name="boost"
                value={choice.product}
                checked={product === choice.product}
                disabled={!usable || busy}
                onChange={() => choose(choice.product)}
                className="mt-1 size-5 shrink-0 accent-primary"
              />
              <span className="min-w-0 flex-1 space-y-0.5">
                <span className="flex flex-wrap items-baseline justify-between gap-x-3">
                  <span className="font-semibold">{choice.name}</span>
                  <span className="font-bold">{choice.price ? money(choice.price.amount_minor, choice.price.currency) : t.notSold}</span>
                </span>
                <span className="block text-sm text-muted">{choice.description}</span>
                {choice.credits > 0 ? <span className="block text-sm">{fill(t.credits, { count: choice.credits })}</span> : null}
                {later ? <span className="block text-sm">{fill(t.startsLater, { date: formatDateTime(choice.starts_at, locale) })}</span> : null}
              </span>
            </label>
          );
        })}
      </fieldset>

      {boost && boost.credits > 0 ? (
        <CheckboxField id="boost-credit" label={t.useCredit} checked={useCredit} disabled={busy} onChange={(event) => setUseCredit(event.currentTarget.checked)} />
      ) : null}

      {codeShown ? (
        <div className="space-y-2">
          <TextField
            id="boost-code"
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
          {t.paymentsClosed}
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
        {busy ? t.working : !totals ? t.choose : totals.total > 0 ? fill(t.pay, { amount: money(totals.total, totals.currency) }) : t.getFree}
      </Button>
      <p className="text-sm text-muted">{t.once}</p>
      <p className="text-sm text-muted">{t.gatewayNote}</p>
      <p className="text-sm">
        <Link href={localePath(locale, "/help/payments")} className="inline-flex min-h-11 items-center text-primary underline">
          {t.refunds}
        </Link>
      </p>
    </div>
  );
}
