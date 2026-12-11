import Link from "next/link";
import { Card } from "@/components/ui/Card";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { formatDate, formatPrice } from "@/i18n/format";
import type { Prices, Pricing } from "@/lib/api/pricing";

/**
 * The price page (K-2-23, PAY-01; 08 MR1, BR9): what is free, how long ads run (from the
 * catalogue), and what Marketeka sells with its prices, each published here before it applies
 * (K-6-01); while nothing is priced, the promise that any price will be published here first. Without the API's
 * answer it still says what never changes: posting is free, and no price comes unannounced.
 */
export function PriceList({ pricing, prices, locale, t }: { pricing: Pricing | null; prices?: Prices | null; locale: Locale; t: Dictionary }) {
  const p = t.pricing;
  const list = new Intl.ListFormat(locale, { style: "long", type: "conjunction" });
  const products = prices?.products ?? [];
  const kinds = (["boost", "plan"] as const).map((kind) => ({ kind, products: products.filter((product) => product.kind === kind) })).filter((group) => group.products.length > 0);

  return (
    <div className="space-y-6">
      <header className="space-y-2">
        <h1 className="text-2xl font-bold">{p.title}</h1>
        <p className="text-lg">{p.intro}</p>
      </header>

      <Card className="space-y-2">
        <h2 className="font-semibold">{p.freeTitle}</h2>
        <ul className="space-y-1">
          {Object.values(p.free).map((item) => (
            <li key={item} className="flex items-start gap-2">
              <Icon name="check" className="mt-0.5 size-5 shrink-0 text-success" />
              <span>{item}</span>
            </li>
          ))}
        </ul>
      </Card>

      {pricing ? (
        <section className="space-y-2" aria-labelledby="pricing-runs">
          <h2 id="pricing-runs" className="text-lg font-semibold">
            {p.runsTitle}
          </h2>
          <p>{fill(p.runs, { days: pricing.lifetime_days })}</p>
          {pricing.exceptions.map((exception) => (
            <p key={exception.days}>{fill(p.exception, { days: exception.days, categories: list.format(exception.categories) })}</p>
          ))}
        </section>
      ) : (
        <p className="text-muted">{p.error}</p>
      )}

      <section className="space-y-2" aria-labelledby="pricing-paid">
        <h2 id="pricing-paid" className="text-lg font-semibold">
          {p.paidTitle}
        </h2>
        {kinds.length === 0 ? (
          <p>{fill(p.paid, { days: pricing?.notice_days ?? 30 })}</p>
        ) : (
          <>
            {/* What Marketeka sells (K-6-01, BR9): each price, and those to come with the day they start. */}
            <p>{fill(p.paidListed, { days: prices?.notice_days ?? pricing?.notice_days ?? 30 })}</p>
            {kinds.map((group) => (
              <div key={group.kind} className="space-y-2">
                <h3 className="font-semibold">{group.kind === "boost" ? p.boosts : p.plans}</h3>
                <ul className="space-y-2">
                  {group.products.map((product) => (
                    <li key={product.code}>
                      <Card className="space-y-1">
                        <p className="font-semibold">{product.name}</p>
                        <p className="text-sm text-muted">{product.description}</p>
                        <ul className="space-y-0.5 text-sm">
                          {product.prices.map((price) => (
                            <li key={`${price.category?.id ?? 0}-${price.starts_at}`} className="tabular-nums">
                              <span className="font-semibold">{formatPrice(price.amount_minor, locale, prices?.currency)}</span>
                              {" · "}
                              {price.category ? price.category.name : p.everyAd}
                              {price.current ? null : ` · ${fill(p.from, { date: formatDate(price.starts_at, locale) })}`}
                            </li>
                          ))}
                        </ul>
                      </Card>
                    </li>
                  ))}
                </ul>
              </div>
            ))}
          </>
        )}
        <p>{p.noMoney}</p>
        {kinds.length > 0 ? (
          <p>
            {/* The published refund policy (K-6-11, PAY-12): a help page, kept by staff. */}
            <Link href={localePath(locale, "/help/payments")} className="inline-flex min-h-11 items-center text-primary underline">
              {p.refunds}
            </Link>
          </p>
        ) : null}
      </section>

      <p>
        <Link href={localePath(locale, "/help/posting")} className="inline-flex min-h-11 items-center text-primary underline">
          {t.help.title}
        </Link>
      </p>
    </div>
  );
}
