import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { AdFigures } from "@/components/account/AdFigures";
import { AppealBox } from "@/components/account/AppealBox";
import { BoostResults } from "@/components/account/BoostResults";
import { ListingTimeline } from "@/components/account/ListingTimeline";
import { MyAdActions } from "@/components/account/MyAdActions";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { formatPriceFor } from "@/lib/ads/price";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { adPath } from "@/lib/ads/url";
import { getBoostResults } from "@/lib/api/figures";
import { getSiteMeta } from "@/lib/api/meta";
import { getMyAppeal, getMyListing } from "@/lib/api/posting";
import { signInPath } from "@/lib/auth/redirect";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * One of the member's ads, after posting (K-2-08, 09 §5.5): sent, in review, live, or returned
 * with the rule and the reason. The ad's id is known only at request time, so everything sits
 * inside Suspense.
 */
export default function MyAdPage({ params }: PageProps<"/[lang]/account/ads/[id]">) {
  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <Skeleton className="h-8 w-1/2" />
            <Skeleton className="h-20" />
            <Skeleton className="h-32" />
          </Card>
        }
      >
        <MyAd params={params} />
      </Suspense>
    </section>
  );
}

async function MyAd({ params }: { params: Promise<{ lang: string; id: string }> }) {
  const { lang, id } = await params;
  if (!isLocale(lang)) notFound();
  const t = getDictionary(lang);
  const [answer, appeal, meta] = await Promise.all([getMyListing(lang, id), getMyAppeal(lang, id), getSiteMeta(lang)]);

  if (answer.status === "missing") notFound();
  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.post.signIn}</p>
        <ButtonLink href={signInPath(lang, localePath(lang, `/account/ads/${id}`))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.account.unavailable}
      </Banner>
    );
  }

  const listing = answer.value;
  // What its boosts did (K-5-08): only an ad that has been on the site can have had one.
  const results = listing.published_at ? await getBoostResults(lang, listing.id) : [];
  return (
    <>
      <h1 className="text-2xl font-bold">{t.account.ad.title}</h1>
      {listing.held ? (
        <Banner tone="caution" role="status">
          {t.account.myAds.heldNote}
        </Banner>
      ) : null}
      <Card className="flex gap-3">
        {listing.cover_url ? (
          // A signed link to the API or the storage: not for Next.js's image optimiser.
          // eslint-disable-next-line @next/next/no-img-element
          <img src={listing.cover_url} alt="" width={96} height={72} className="h-18 w-24 shrink-0 rounded-lg object-cover" />
        ) : null}
        <div className="min-w-0 space-y-1">
          <p className="font-semibold">{listing.title}</p>
          {listing.price ? <p className="font-bold">{formatPriceFor({ ...listing.price, period: listing.price_period }, lang, t.ad.per)}</p> : null}
          <p className="text-sm text-muted">
            {[listing.category.path.join(" › "), listing.place ? `${listing.place.city}, ${listing.place.district}` : null, listing.photo_count > 0 ? fill(t.account.ad.photos, { count: listing.photo_count }) : null]
              .filter(Boolean)
              .join(" · ")}
          </p>
        </div>
      </Card>
      <Card className="space-y-5">
        <ListingTimeline listing={listing} locale={lang} t={t.account.ad} />
        <AppealBox locale={lang} listingId={listing.id} appeal={appeal} t={{ ...t.account.ad.appeal, network: t.errors.network, unknown: t.errors.unknown }} />
      </Card>
      {listing.published_at ? (
        <Card className="space-y-3">
          <h2 className="font-semibold">{t.account.myAds.figures.title}</h2>
          <AdFigures stats={listing.stats} t={t.account.myAds.figures} detailed />
        </Card>
      ) : null}
      {results.length > 0 ? (
        <Card>
          <BoostResults results={results} locale={lang} t={t.account.myAds.boostResults} />
        </Card>
      ) : null}
      <MyAdActions
        locale={lang}
        listing={listing}
        t={{ ...t.account.myAds, network: t.errors.network, unknown: t.errors.unknown }}
        boost={meta.features.member_checkout === true ? t.checkout.boost : undefined}
      />
      <div className="flex flex-col gap-2 sm:flex-row">
        {listing.status === "live" && !listing.held ? (
          <ButtonLink href={adPath(lang, listing.slug, listing.id)} variant="secondary">
            {t.account.ad.viewAd}
          </ButtonLink>
        ) : null}
        <ButtonLink href={localePath(lang, "/post")}>{t.account.ad.postAnother}</ButtonLink>
        <ButtonLink href={localePath(lang, "/account/ads")} variant="ghost">
          {t.account.myAds.title}
        </ButtonLink>
      </div>
    </>
  );
}
