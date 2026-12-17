import type { Metadata } from "next";
import { notFound, permanentRedirect } from "next/navigation";
import { Suspense } from "react";
import { AdView } from "@/components/ad/AdView";
import { OwnerStrip } from "@/components/ad/OwnerStrip";
import { ownerStripText } from "@/components/ad/ownerStripText";
import { SimilarAds } from "@/components/ad/SimilarAds";
import { RecordView } from "@/components/recent/RecentlyViewed";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { alternatesFor } from "@/i18n/metadata";
import { localePath } from "@/i18n/paths";
import { plainDescription } from "@/lib/ads/description";
import { adPath, adSubPath, parseAdSegment } from "@/lib/ads/url";
import { adStructuredData, scriptJson, siteUrl } from "@/lib/ads/structured";
import { getAd } from "@/lib/api/ads";
import { getSiteMeta } from "@/lib/api/meta";
import { adCrumbs } from "@/lib/seo/crumbs";

/**
 * The ad's title, its first lines, canonical and hreflang links, and its cover for sharing
 * (12 §3.6). A sold or ended ad, and one that is gone, is not indexed. It reads the address, so
 * it streams with the page.
 */
export async function generateMetadata({ params }: PageProps<"/[lang]/ad/[ad]">): Promise<Metadata> {
  const { lang, ad: segment } = await params;
  if (!isLocale(lang)) return {};
  const parsed = parseAdSegment(segment);
  const answer = parsed ? await getAd(lang, parsed.id) : null;
  if (answer?.status !== "ok") {
    return { title: getDictionary(lang).ad.goneTitle, robots: { index: false, follow: true } };
  }

  const ad = answer.ad;
  const title = ad.place ? `${ad.title} · ${ad.place.city}` : ad.title;
  const description = plainDescription(ad.description).slice(0, 160);
  const cover = ad.photos[0];

  return {
    title,
    description,
    alternates: alternatesFor(lang, adSubPath(ad.slug, ad.id)),
    ...(ad.available ? {} : { robots: { index: false, follow: true } }),
    openGraph: {
      title,
      description,
      ...(cover?.full ? { images: [{ url: cover.full, width: cover.width ?? undefined, height: cover.height ?? undefined }] } : {}),
    },
  };
}

/**
 * An ad page (K-2-12, 09 §5.4): /{lang}/ad/{slug}-{id}. The id is known only at request time, so
 * the page streams inside Suspense; the ad itself comes from a short cache, the same for
 * everyone. Nothing about the visitor is drawn on the server: the owner's strip asks in the
 * browser, so the edge may keep one copy of the page for everyone (K-3-18).
 */
export default function AdPage({ params }: PageProps<"/[lang]/ad/[ad]">) {
  return (
    // data-tinted-page: the page turns light grey under the ad's white cards (D30, globals.css).
    <section data-tinted-page="" className="mx-auto max-w-3xl space-y-8 lg:max-w-none">
      <Suspense fallback={<Loading />}>
        <AdContent params={params} />
      </Suspense>
    </section>
  );
}

async function AdContent({ params }: { params: Promise<{ lang: string; ad: string }> }) {
  const { lang, ad: segment } = await params;
  if (!isLocale(lang)) notFound();
  const parsed = parseAdSegment(segment);
  if (!parsed) notFound();
  const t = getDictionary(lang);
  const [answer, meta] = await Promise.all([getAd(lang, parsed.id), getSiteMeta(lang)]);

  if (answer.status === "missing") notFound();
  if (answer.status === "gone") {
    // HTTP 410 (12 §3.6): set by the proxy before the page streams (K-3-17). The page says it in
    // words and offers live ads like it.
    return (
      <>
        <Card className="space-y-3">
          <h1 className="text-xl font-bold">{t.ad.goneTitle}</h1>
          <p>{t.ad.goneText}</p>
          <ButtonLink href={localePath(lang, "")}>{t.ad.home}</ButtonLink>
        </Card>
        <Suspense fallback={null}>
          <SimilarAds id={parsed.id} locale={lang} t={t} />
        </Suspense>
      </>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.ad.error}
      </Banner>
    );
  }

  const ad = answer.ad;
  // One address per ad (12 §3.3): an old or wrong slug goes to the right one.
  if (parsed.slug !== ad.slug) permanentRedirect(adPath(lang, ad.slug, ad.id));
  const site = siteUrl();

  return (
    <>
      <OwnerStrip id={ad.id} locale={lang} t={ownerStripText(t)} />
      <AdView ad={ad} locale={lang} t={t} now={new Date(answer.at)} shops={meta.features.business_accounts === true} shareUrl={site + adPath(lang, ad.slug, ad.id)} />
      {/* Recently viewed (K-4-15): the member's account, or a guest's device. */}
      <RecordView id={ad.id} locale={lang} />
      <Suspense fallback={null}>
        <SimilarAds id={ad.id} locale={lang} t={t} />
      </Suspense>
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{
          __html: scriptJson(adStructuredData(ad, site + adPath(lang, ad.slug, ad.id), adCrumbs(t, lang, ad, adPath(lang, ad.slug, ad.id)), site, ad.seller.name ?? t.ad.unnamed)),
        }}
      />
    </>
  );
}

function Loading() {
  return (
    <div className="space-y-3 lg:grid lg:grid-cols-[minmax(0,1fr)_22rem] lg:gap-10 lg:space-y-0" aria-busy="true">
      <Skeleton className="aspect-[4/3] rounded-2xl" />
      <div className="space-y-3">
        <Skeleton className="h-8 w-2/3" />
        <Skeleton className="h-9 w-1/2" />
        <Skeleton className="h-24" />
      </div>
    </div>
  );
}
