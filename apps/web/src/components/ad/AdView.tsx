import { Breadcrumbs } from "@/components/shell/Breadcrumbs";
import { adCrumbs } from "@/lib/seo/crumbs";
import { localePath } from "@/i18n/paths";
import { periodWord } from "@/lib/ads/price";
import { adPath } from "@/lib/ads/url";
import Link from "next/link";
import type { ReactNode } from "react";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { Card } from "@/components/ui/Card";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatPrice, formatRelative } from "@/i18n/format";
import type { Ad } from "@/lib/api/ads";
import { FavouriteButton } from "@/components/favourites/FavouriteButton";
import { favouriteText } from "@/components/favourites/favouriteText";
import { TrustFacts } from "@/components/trust/TrustFacts";
import { ShowAllPhotos } from "@/components/pwa/AppParts";
import { ContactActions } from "./ContactActions";
import { Description } from "./Description";
import { PhotoViewer } from "./PhotoViewer";

/**
 * An ad page (K-2-12, 09 §5.4): the photos, the title and price, the place and age, the key facts
 * and the rest, the seller's own words in their own language, the seller, the category's safety
 * advice, "Report this ad" (K-4-08), and the ways to reach the seller that they offer. A sold or
 * ended ad says so first.
 */
export function AdView({ ad, locale, t, now, shops = false }: { ad: Ad; locale: Locale; t: Dictionary; now: Date; shops?: boolean }) {
  const a = t.ad;
  const per = ad.price ? periodWord(ad.price.period, a.per) : null;
  const keyFacts = ad.facts.filter((fact) => fact.key);

  return (
    <article className="space-y-5">
      <Breadcrumbs crumbs={adCrumbs(t, locale, ad, adPath(locale, ad.slug, ad.id))} label={t.common.breadcrumb} />

      {!ad.available ? (
        <Banner tone="caution" title={ad.status === "sold" ? a.sold : a.ended} role="status">
          {a.unavailable}
        </Banner>
      ) : null}

      {/* One column on phones, in reading order: photos, title and price, the details, the seller,
          the safety advice, and last the ways to reach the seller (a bar over the foot of the screen).
          Wide screens keep that order but lay it out in two columns: the photos and the details on
          the left; on the right the title and price, and under them the ways to reach the seller,
          which stay in view while the details scroll. */}
      <div className="space-y-6 lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:grid-rows-[auto_1fr_auto] lg:gap-x-10 lg:gap-y-6 lg:space-y-0">
        <div className="lg:col-start-1 lg:row-span-2 lg:row-start-1">
          <Gallery ad={ad} t={a} showAll={fill(t.pwa.showPhotos, { count: ad.photos.length })} />
        </div>

        <header className="relative z-10 mx-3 -mt-16 space-y-2 rounded-2xl border border-line/70 bg-bg p-4 shadow-raised sm:mx-6 lg:col-start-2 lg:row-start-1 lg:mx-0 lg:mt-0 lg:self-start lg:p-5 lg:shadow-card">
          <h1 className="text-2xl leading-tight font-bold" lang={ad.text_lang ?? undefined}>
            {ad.title}
          </h1>
          {ad.price ? (
            <p className="flex flex-wrap items-center gap-2">
              <span className="text-3xl font-extrabold tabular-nums">
                {formatPrice(ad.price.amount_minor, locale, ad.price.currency)}
                {per ? <span className="ms-1.5 text-base font-semibold text-muted">{per}</span> : null}
              </span>
              {ad.negotiable ? <Badge>{a.negotiable}</Badge> : null}
              {ad.urgent ? <Badge tone="paid">{a.urgent}</Badge> : null}
            </p>
          ) : null}
          <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted">
            {ad.place ? (
              <span className="inline-flex items-center gap-1">
                <Icon name="pin" className="size-4" />
                {`${ad.place.city}, ${ad.place.district}`}
              </span>
            ) : null}
            {ad.published_at ? (
              <span className="inline-flex items-center gap-1">
                <Icon name="clock" className="size-4" />
                {fill(a.posted, {
                  time: formatRelative(ad.published_at, locale, now),
                })}
              </span>
            ) : null}
          </p>
          {ad.available ? (
            <div className="pt-1">
              <FavouriteButton id={ad.id} locale={locale} t={favouriteText(t)} variant="page" />
            </div>
          ) : null}
        </header>

        <div className="space-y-6 lg:col-start-1 lg:row-start-3">
          {keyFacts.length > 0 ? (
            <Section title={a.keyFacts}>
              <ul className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                {keyFacts.map((fact) => (
                  <li key={fact.field} className="rounded-xl bg-surface px-3 py-2.5">
                    <span className="block text-xs text-muted">{fact.field}</span>
                    <span className="block font-semibold">{fact.label}</span>
                  </li>
                ))}
              </ul>
            </Section>
          ) : null}

          {ad.facts.length > 0 ? (
            <details className="rounded-xl border border-line p-4" open={keyFacts.length === 0}>
              <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 font-semibold [&::-webkit-details-marker]:hidden">
                {a.allFacts}
                <Icon name="chevronDown" className="size-5 text-muted transition-transform duration-150 in-open:rotate-180" />
              </summary>
              <dl className="mt-2 grid grid-cols-2 gap-x-4 text-sm">
                {ad.facts.map((fact) => (
                  <div key={fact.field} className="contents">
                    <dt className="border-t border-line py-2 text-muted">{fact.field}</dt>
                    <dd className="border-t border-line py-2 font-medium">{fact.label}</dd>
                  </div>
                ))}
              </dl>
            </details>
          ) : null}

          <Section title={a.description}>
            {/* The seller's own words, in the language they wrote (12 §3.7), with their bold words and lists. */}
            <Description text={ad.description} lang={ad.text_lang ?? undefined} />
          </Section>

          <Card className="space-y-3">
            <h2 className="text-lg font-bold">{a.seller}</h2>
            <div className="flex items-center gap-3">
              <span className="flex size-12 shrink-0 items-center justify-center rounded-full bg-primary-soft text-primary">
                <Icon name="user" className="size-6" />
              </span>
              <p className="min-w-0">
                {/* A verified business goes by the name staff checked on its papers (K-5-01). */}
                <span className="block font-semibold">{ad.seller.verified_business ?? ad.seller.name ?? a.unnamed}</span>
                <span className="block text-sm text-muted">{ad.seller.kind === "trader" ? a.trader : a.private}</span>
              </p>
            </div>
            <TrustFacts facts={ad.seller} locale={locale} t={t} />
            {ad.seller.id ? (
              <p className="flex flex-wrap gap-x-5">
                {/* A verified business's shop page (K-5-03), while business accounts are open. */}
                {shops && ad.seller.verified_business ? (
                  <Link
                    href={localePath(locale, `/shop/${ad.seller.id}`)}
                    className="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-primary hover:underline"
                  >
                    {t.shop.visit}
                    <Icon name="chevronRight" className="size-4" />
                  </Link>
                ) : null}
                <Link
                  href={localePath(locale, `/seller/${ad.seller.id}`)}
                  className="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-primary hover:underline"
                >
                  {a.viewProfile}
                  <Icon name="chevronRight" className="size-4" />
                </Link>
              </p>
            ) : null}
          </Card>

          {ad.safety ? (
            <Banner tone="caution" title={a.safety}>
              <p>{ad.safety.short}</p>
              {ad.safety.checklist.length > 0 ? (
                <ul className="mt-2 list-disc space-y-1 ps-5">
                  {ad.safety.checklist.map((item) => (
                    <li key={item}>{item}</li>
                  ))}
                </ul>
              ) : null}
              <p className="mt-2">
                <Link href={localePath(locale, `/safety/${ad.safety.key}`)} className="underline">
                  {t.safety.more}
                </Link>
              </p>
            </Banner>
          ) : null}

          {ad.available ? (
            // The same for everyone (the page is cached): whoever follows it signs in there.
            <p>
              <Link
                href={`${adPath(locale, ad.slug, ad.id)}/report`}
                className="inline-flex min-h-11 items-center gap-2 text-sm text-muted underline hover:text-fg"
              >
                <Icon name="flag" className="size-4" />
                {a.report}
              </Link>
            </p>
          ) : null}
        </div>

        {ad.available ? (
          <div className="lg:col-start-2 lg:row-span-2 lg:row-start-2">
            {/* A bar over the foot of the screen on phones and tablets (above the bottom bar on a
                phone; globals.css gives the page's foot room for it), a panel that stays in view on
                wide screens. Drawn here, on the server, so its look is not part of the page's
                JavaScript (K-3-19). */}
            <div
              data-contact-bar=""
              className="fixed inset-x-0 bottom-[calc(3.5rem+1px+env(safe-area-inset-bottom))] z-10 border-t border-line bg-bg/95 px-4 py-3 shadow-bar lg:sticky lg:top-24 lg:bottom-auto lg:z-auto lg:rounded-2xl lg:border lg:bg-bg lg:p-5 lg:shadow-card"
            >
              <div className="mx-auto max-w-3xl lg:max-w-none">
                <ContactActions
                  locale={locale}
                  adId={ad.id}
                  contact={ad.contact}
                  botSiteKey={process.env.NEXT_PUBLIC_TURNSTILE_SITE_KEY || undefined}
                  t={{ ...a, network: t.errors.network, unknown: t.errors.unknown }}
                />
              </div>
            </div>
          </div>
        ) : null}
      </div>
    </article>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className="space-y-3">
      <h2 className="text-lg font-bold">{title}</h2>
      {children}
    </section>
  );
}

/**
 * The photos: one large with arrows and "3/5", the small ones under it to jump to (PhotoViewer).
 * Without photos, a quiet panel that says so.
 */
function Gallery({ ad, t, showAll }: { ad: Ad; t: Dictionary["ad"]; showAll: string }) {
  if (ad.photos.length === 0) {
    return (
      <div className="flex aspect-[4/3] flex-col items-center justify-center gap-2 rounded-3xl bg-panel pb-10 text-on-panel lg:pb-0">
        <Icon name="image" className="size-10 opacity-70" />
        <span>{t.noPhotos}</span>
      </div>
    );
  }

  return (
    // With data saver on (K-4-23), only the cover loads; the others wait for "Show all photos".
    // On the pale yellow panel (D24); on phones the title's card rests on its foot.
    <div className="space-y-2 rounded-3xl bg-panel p-2 pb-14 sm:p-3 sm:pb-16 lg:pb-3" data-saver-gallery="">
      <PhotoViewer title={ad.title} photos={ad.photos} t={{ photos: t.photos, photo: t.photo, previous: t.previousPhoto, next: t.nextPhoto }} />
      {ad.photos.length > 1 ? <ShowAllPhotos label={showAll} /> : null}
    </div>
  );
}
