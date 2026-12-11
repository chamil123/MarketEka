import Link from "next/link";
import { AdCard } from "@/components/search/AdCard";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import type { SellerProfile as Seller } from "@/lib/api/sellers";

/**
 * A seller's live ads, the newest first, a page at a time (K-2-13): on their profile and on their
 * shop page (K-5-03). `here` is the page's own address, without ?page=.
 */
export function SellerAds({ seller, here, locale, t, now, headingId = "seller-ads" }: { seller: Seller; here: string; locale: Locale; t: Dictionary; now: Date; headingId?: string }) {
  const s = t.seller;

  return (
    <section className="space-y-3" aria-labelledby={headingId}>
      <h2 id={headingId} className="text-lg font-semibold">
        {s.ads}
      </h2>
      {seller.ads.length === 0 ? (
        <p className="text-muted">{s.noAds}</p>
      ) : (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
          {seller.ads.map((ad, index) => (
            <li key={ad.id}>
              <AdCard ad={ad} locale={locale} t={t} now={now} layout="grid" priority={index < 2} />
            </li>
          ))}
        </ul>
      )}
      {seller.last_page > 1 ? (
        <nav aria-label={t.search.pages} className="flex items-center justify-between gap-3 pt-2">
          {seller.page > 1 ? (
            <Link href={seller.page === 2 ? here : `${here}?page=${seller.page - 1}`} rel="prev" className="inline-flex min-h-11 items-center text-primary underline">
              {t.search.previous}
            </Link>
          ) : (
            <span />
          )}
          <p className="text-sm text-muted" aria-current="page">
            {fill(t.search.page, { page: seller.page, pages: seller.last_page })}
          </p>
          {seller.page < seller.last_page ? (
            <Link href={`${here}?page=${seller.page + 1}`} rel="next" className="inline-flex min-h-11 items-center text-primary underline">
              {t.search.next}
            </Link>
          ) : (
            <span />
          )}
        </nav>
      ) : null}
    </section>
  );
}
