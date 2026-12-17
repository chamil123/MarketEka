import Link from "next/link";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatPriceFor } from "@/lib/ads/price";
import { adPath } from "@/lib/ads/url";
import type { Ad } from "@/lib/api/ads";
import { CompareRemove } from "./CompareButton";

/**
 * The names of the rows: every field any of the ads gives, in the order of the category's form
 * (the first ad's order, then whatever only a later ad has). Category fields are data: no row is
 * written for a category by hand.
 */
export function compareRows(ads: readonly Pick<Ad, "facts">[]): string[] {
  const rows: string[] = [];
  for (const ad of ads) {
    for (const fact of ad.facts) {
      if (!rows.includes(fact.field)) rows.push(fact.field);
    }
  }
  return rows;
}

/**
 * Up to 3 ads side by side (K-5-15, BUY-02): each ad a column with its photo, title and link; the
 * rows are the price, the place, the seller, then every field of the category. A field an ad does
 * not give says so in words, not with an empty cell. On a phone the table scrolls sideways and
 * the row names stay in view.
 */
export function CompareTable({ ads, locale, t }: { ads: readonly Ad[]; locale: Locale; t: Dictionary }) {
  const c = t.compare;
  const ids = ads.map((ad) => ad.id);
  const cell = "border-t border-line px-3 py-2 align-top";
  const head = "sticky start-0 z-10 w-28 min-w-28 border-t border-line bg-bg px-3 py-2 text-start align-top text-sm font-normal text-muted";
  const none = <span className="text-muted">{c.noValue}</span>;

  return (
    <div className="overflow-x-auto rounded-xl border border-line bg-bg">
      <table className="w-full border-collapse text-sm">
        <caption className="sr-only">{c.tableLabel}</caption>
        <thead>
          <tr>
            <th scope="col" className="sticky start-0 z-10 w-28 min-w-28 bg-bg px-3 py-2 text-start align-bottom text-sm font-normal text-muted">
              {c.detail}
            </th>
            {ads.map((ad) => (
              <th key={ad.id} scope="col" className="min-w-40 px-3 py-3 text-start align-top font-normal">
                {ad.photos[0]?.thumb ? (
                  // A link from the API or the storage: not for Next.js's image optimiser.
                  // eslint-disable-next-line @next/next/no-img-element
                  <img src={ad.photos[0].thumb} alt="" width={160} height={120} loading="lazy" className="mb-2 aspect-4/3 w-full rounded-lg bg-surface object-cover" />
                ) : null}
                <Link href={adPath(locale, ad.slug, ad.id)} className="block font-semibold text-primary underline" lang={ad.text_lang ?? undefined}>
                  {ad.title}
                </Link>
                {ad.available ? null : <span className="mt-1 block text-warning">{c.gone}</span>}
                <CompareRemove ids={ids} id={ad.id} locale={locale} label={fill(c.removeAd, { title: ad.title })}>
                  {t.recent.remove}
                </CompareRemove>
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          <tr>
            <th scope="row" className={head}>
              {c.price}
            </th>
            {ads.map((ad) => (
              <td key={ad.id} className={`${cell} text-base font-bold`}>
                {ad.price ? formatPriceFor(ad.price, locale, t.ad.per) : none}
              </td>
            ))}
          </tr>
          <tr>
            <th scope="row" className={head}>
              {c.place}
            </th>
            {ads.map((ad) => (
              <td key={ad.id} className={cell}>
                {ad.place ? `${ad.place.city}, ${ad.place.district}` : none}
              </td>
            ))}
          </tr>
          <tr>
            <th scope="row" className={head}>
              {c.seller}
            </th>
            {ads.map((ad) => (
              <td key={ad.id} className={cell}>
                {ad.seller.kind === "trader" ? t.ad.trader : t.ad.private}
              </td>
            ))}
          </tr>
          {compareRows(ads).map((field) => (
            <tr key={field}>
              <th scope="row" className={head}>
                {field}
              </th>
              {ads.map((ad) => (
                <td key={ad.id} className={cell}>
                  {ad.facts.find((fact) => fact.field === field)?.label ?? none}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
