import Link from "next/link";
import { AdCard } from "@/components/search/AdCard";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatPrice } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import type { SavedAdsPage } from "@/lib/api/favourites";
import { FavouriteButton } from "./FavouriteButton";
import { favouriteText } from "./favouriteText";

/**
 * The member's saved ads (K-4-11, 09 §5.8 "Favourites"; /{lang}/favourites): the newest saved
 * first, 24 a page, each as it is now. One that costs less than when it was saved says what it
 * cost then (K-5-16). An ad no longer on the site says so; one whose page is gone
 * is its title alone, with its heart to take it off the list.
 */
export function SavedAds({ page, locale, t, now }: { page: SavedAdsPage; locale: Locale; t: Dictionary; now: Date }) {
  const f = t.favourites;
  const here = localePath(locale, "/favourites");

  if (page.ads.length === 0) return <p className="text-muted">{f.empty}</p>;

  return (
    <div className="space-y-4">
      <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
        {page.ads.map((saved, index) => (
          <li key={saved.ad.id} className="space-y-1">
            {saved.shown ? (
              <AdCard ad={saved.ad} locale={locale} t={t} now={now} layout="grid" priority={index < 2} refreshOnSave level={2} />
            ) : (
              <div className="flex h-full items-start justify-between gap-2 rounded-xl border border-line p-3">
                {/* No title while the ad's words wait for review or were refused (the API leaves them out). */}
                <p className="line-clamp-3 font-semibold text-muted" lang={saved.ad.title ? (saved.ad.text_lang ?? undefined) : undefined}>
                  {saved.ad.title || f.unavailable}
                </p>
                <FavouriteButton id={saved.ad.id} locale={locale} t={favouriteText(t)} refresh />
              </div>
            )}
            {saved.price_was_minor !== null && saved.ad.price ? (
              // It costs less than when the member saved it (K-5-16): what it cost then.
              <p className="flex items-start gap-1 text-sm font-semibold text-success">
                <Icon name="info" className="mt-0.5 size-4" />
                {fill(f.priceWas, { price: formatPrice(saved.price_was_minor, locale, saved.ad.price.currency) })}
              </p>
            ) : null}
            {saved.available || !saved.ad.title ? null : (
              <p className="flex items-center gap-1 text-sm text-muted">
                <Icon name="info" className="size-4" />
                {f.unavailable}
              </p>
            )}
          </li>
        ))}
      </ul>
      {page.last_page > 1 ? (
        <nav aria-label={t.search.pages} className="flex items-center justify-between gap-3 pt-2">
          {page.page > 1 ? (
            <Link href={page.page === 2 ? here : `${here}?page=${page.page - 1}`} rel="prev" className="inline-flex min-h-11 items-center text-primary underline">
              {t.search.previous}
            </Link>
          ) : (
            <span />
          )}
          <p className="text-sm text-muted" aria-current="page">
            {fill(t.search.page, { page: page.page, pages: page.last_page })}
          </p>
          {page.page < page.last_page ? (
            <Link href={`${here}?page=${page.page + 1}`} rel="next" className="inline-flex min-h-11 items-center text-primary underline">
              {t.search.next}
            </Link>
          ) : (
            <span />
          )}
        </nav>
      ) : null}
    </div>
  );
}
