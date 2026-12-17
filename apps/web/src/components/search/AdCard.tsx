import Link from "next/link";
import { clickEvent } from "@/lib/analytics/events";
import { FavouriteButton } from "@/components/favourites/FavouriteButton";
import { favouriteText } from "@/components/favourites/favouriteText";
import { Badge } from "@/components/ui/Badge";
import { cx } from "@/components/ui/cx";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatPrice, formatRelative } from "@/i18n/format";
import { periodWord } from "@/lib/ads/price";
import { adPath } from "@/lib/ads/url";
import type { SearchAdCard } from "@/lib/api/search";

/** The words a card uses: what a list drawn in the browser sends it (K-4-15), not the whole dictionary. */
export type CardText = Pick<Dictionary, "ad" | "favourites" | "errors" | "pwa">;

/** Those words from the dictionary. */
export function cardText(t: Dictionary): CardText {
  return { ad: t.ad, favourites: t.favourites, errors: t.errors, pwa: t.pwa };
}

/**
 * An ad in a list of results (K-3-10, 09 §5.3), in reading order: the cover with the photo count,
 * the title (two lines at most), the price in bold, up to three key facts from the category, the
 * town and the time, and fact badges: "Phone verified" when the seller proved a number (K-4-09),
 * "Trader" when a business sells it. Photo left on a phone, on top in the
 * grid of wider screens. The whole card is one link, through its title: a screen reader hears
 * the title as the link and the rest as its description.
 *
 * The photo is a signed or public link from the API: a plain <img>, lazy, not next/image. The
 * title is the seller's own text, marked with the language it was written in.
 */
export function AdCard({
  ad,
  locale,
  t,
  now,
  priority = false,
  layout = "list",
  refreshOnSave = false,
  result,
  level = 3,
  paid,
}: {
  ad: SearchAdCard;
  locale: Locale;
  t: CardText;
  now: Date;
  priority?: boolean;
  /** list: photo left on a phone, on top from small screens up; grid: photo on top always (two columns on a phone). */
  layout?: "list" | "grid";
  /** The page lists saved ads: drawn again when the heart changes (K-4-11). */
  refreshOnSave?: boolean;
  /** A result of a search: opening it is counted with its place in the results (K-4-25). */
  result?: { position: number; page: number };
  /** The title's heading level: 3 under a section's h2, 2 on a page whose list follows its h1 directly. */
  level?: 2 | 3;
  /** The card sits in a paid slot (K-6-06, BR8): its label ("Top ad", "Featured"). */
  paid?: string;
}) {
  const Title = level === 2 ? "h2" : "h3";
  const grid = layout === "grid";
  const per = ad.price ? periodWord(ad.price.period, t.ad.per) : null;
  const where = [ad.place?.city, ad.published_at ? formatRelative(ad.published_at, locale, now) : null].filter(Boolean).join(" · ");
  return (
    <article
      className={cx(
        "group relative flex rounded-xl border border-line bg-bg shadow-card transition duration-150 hover:-translate-y-0.5 hover:border-field/50 hover:shadow-raised",
        grid ? "h-full flex-col" : "gap-3 p-2 sm:h-full sm:flex-col sm:gap-0 sm:p-0",
      )}
    >
      <div className={cx("relative shrink-0 overflow-hidden", grid ? "w-full rounded-t-xl" : "w-32 self-start rounded-lg sm:w-full sm:self-auto sm:rounded-b-none sm:rounded-t-xl")}>
        {ad.photo ? (
          <>
            {/* A link from the API or the storage: not for Next.js's image optimiser. With data saver
                on (K-4-23), a card below the first is drawn without it, so it is never fetched. */}
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src={ad.photo}
              alt=""
              width={320}
              height={240}
              loading={priority ? "eager" : "lazy"}
              decoding="async"
              data-saver-defer={priority ? undefined : ""}
              className="aspect-[4/3] w-full bg-surface object-cover"
            />
            {priority ? null : (
              <div data-saver-only="" className="aspect-[4/3] w-full flex-col items-center justify-center gap-1 bg-surface px-1 text-center text-xs text-muted">
                <Icon name="image" className="size-6" />
                <span>{t.pwa.photoHidden}</span>
              </div>
            )}
          </>
        ) : (
          <div className="flex aspect-[4/3] w-full flex-col items-center justify-center gap-1.5 bg-panel text-xs text-on-panel">
            <Icon name="image" className="size-7 opacity-70" />
            <span>{t.ad.noPhotos}</span>
          </div>
        )}
        {paid || ad.urgent ? (
          // Paid labels (K-6-06, BR8): amber, on the photo, so a paid card is never taken for a found one.
          <p className="absolute top-1.5 left-1.5 flex flex-wrap gap-1">
            {paid ? <Badge tone="paid">{paid}</Badge> : null}
            {ad.urgent ? <Badge tone="paid">{t.ad.urgent}</Badge> : null}
          </p>
        ) : null}
        {/* Above the card's link, which covers the whole card (K-4-11). */}
        <div className="absolute top-0 right-0">
          <FavouriteButton id={ad.id} locale={locale} t={favouriteText(t)} refresh={refreshOnSave} />
        </div>
        {ad.photo_count > 1 ? (
          <span className="absolute bottom-1.5 left-1.5 inline-flex items-center gap-1 rounded-full bg-ink/75 px-2 py-0.5 text-xs font-semibold text-on-ink">
            <Icon name="camera" className="size-3.5" />
            <span aria-hidden="true">{ad.photo_count}</span>
            <span className="sr-only">{fill(t.ad.photos, { count: ad.photo_count })}</span>
          </span>
        ) : null}
      </div>

      <div className={cx("flex min-w-0 flex-1 flex-col gap-1", grid ? "p-2.5 sm:p-3" : "sm:p-3")}>
        <Title className="line-clamp-2 font-semibold leading-snug" lang={ad.text_lang ?? undefined}>
          <Link href={adPath(locale, ad.slug, ad.id)} {...(result ? clickEvent("search.click", result) : {})} className="after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-primary">
            {ad.title}
          </Link>
        </Title>
        {ad.price ? (
          <p className="text-lg leading-tight font-bold tabular-nums">
            {formatPrice(ad.price.amount_minor, locale, ad.price.currency)}
            {per ? <span className="ms-1 text-sm font-medium text-muted">{per}</span> : null}
          </p>
        ) : null}
        {ad.reserved ? (
          // Kept for a buyer by its seller (K-5-07): a plain label, never the paid amber.
          <p>
            <Badge icon="clock">{t.ad.reserved}</Badge>
          </p>
        ) : null}
        {ad.facts.length > 0 ? <p className="line-clamp-1 text-sm">{ad.facts.join(" · ")}</p> : null}
        {where ? (
          <p className="mt-auto flex items-center gap-1 pt-1 text-xs text-muted">
            {ad.place?.city ? <Icon name="pin" className="size-3.5" /> : null}
            <span className="min-w-0 truncate">{where}</span>
          </p>
        ) : null}
        {ad.seller_verified_business || ad.seller_phone_verified || ad.seller_kind === "trader" ? (
          // Fact badges (09 §5.3, K-4-09): each says what was checked, never "safe". A verified
          // business (K-5-01) is a trader whose papers staff checked: one badge says both.
          <p className={cx("flex flex-wrap gap-1 pt-0.5", !where && "mt-auto")}>
            {ad.seller_verified_business ? (
              <Badge tone="verified" icon="shield">
                {t.ad.verifiedBusiness}
              </Badge>
            ) : null}
            {ad.seller_phone_verified ? <Badge tone="verified">{t.ad.phoneVerified}</Badge> : null}
            {ad.seller_kind === "trader" && !ad.seller_verified_business ? <Badge>{t.ad.trader}</Badge> : null}
          </p>
        ) : null}
      </div>
    </article>
  );
}
