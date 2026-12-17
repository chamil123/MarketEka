import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { AdFigures } from "@/components/account/AdFigures";
import { MyAdActions } from "@/components/account/MyAdActions";
import { daysLeft } from "@/lib/ads/days";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { cx } from "@/components/ui/cx";
import { EmptyState, Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { formatPriceFor } from "@/lib/ads/price";
import { fill } from "@/i18n/fill";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { adPath } from "@/lib/ads/url";
import { getSiteMeta } from "@/lib/api/meta";
import { getMyListingCounts, getMyListings, type MyListing } from "@/lib/api/posting";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/ads">): Promise<Metadata> {
  return pageMetadata(params, "/account/ads", (lang) => getDictionary(lang).account.myAds.title, { robots: { index: false, follow: false } });
}

/** The tabs of My ads, in the order of 09 §5.9. */
const TABS = ["live", "pending_review", "returned", "paused", "sold", "expired", "removed"] as const;
type Tab = (typeof TABS)[number];

/**
 * My ads (K-2-14, 09 §5.9): the seller's ads by status, each with what they may do now. The list
 * reads the session and the address, so it streams inside Suspense.
 */
export default async function MyAdsPage({ params, searchParams }: PageProps<"/[lang]/account/ads">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-3xl space-y-5">
      <h1 className="text-2xl font-bold">{t.account.myAds.title}</h1>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-10" />
            <Skeleton className="h-24" />
            <Skeleton className="h-24" />
          </div>
        }
      >
        <MyAdsList locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function MyAdsList({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const query = await searchParams;
  const status = TABS.find((tab) => tab === query.status) ?? null;
  const page = Math.max(1, Number(query.page) || 1);
  const [answer, counts, meta] = await Promise.all([getMyListings(locale, status, page), getMyListingCounts(locale), getSiteMeta(locale)]);
  const boost = meta.features.member_checkout === true ? t.checkout.boost : undefined;
  const m = t.account.myAds;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.account.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/ads"))} size="lg" block>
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

  const href = (tab: Tab | null, p = 1) => `${localePath(locale, "/account/ads")}${tab || p > 1 ? `?${new URLSearchParams({ ...(tab ? { status: tab } : {}), ...(p > 1 ? { page: String(p) } : {}) })}` : ""}`;
  const { ads, lastPage } = answer.value;

  return (
    <>
      <nav aria-label={m.status}>
        <ul className="flex gap-2 overflow-x-auto pb-1 text-sm">
          {[null, ...TABS].map((tab) => (
            <li key={tab ?? "all"} className="shrink-0">
              <Link
                href={href(tab)}
                aria-current={tab === status ? "page" : undefined}
                className={cx("inline-flex min-h-11 items-center rounded-full border px-4", tab === status ? "border-primary bg-primary-soft font-semibold text-primary" : "border-line")}
              >
                {tab ? `${m.statuses[tab]} ${counts[tab] ?? 0}` : m.all}
              </Link>
            </li>
          ))}
        </ul>
      </nav>

      {ads.length === 0 ? (
        <EmptyState title={m.empty} action={<ButtonLink href={localePath(locale, "/post")}>{m.postFirst}</ButtonLink>} />
      ) : (
        <ul className="space-y-3">
          {ads.map((ad) => (
            <li key={ad.id}>
              <AdRow ad={ad} locale={locale} t={t} boost={boost} />
            </li>
          ))}
        </ul>
      )}

      {lastPage > 1 ? (
        <nav className="flex justify-between text-sm" aria-label={m.title}>
          {page > 1 ? <Link href={href(status, page - 1)} className="text-primary underline">{m.previous}</Link> : <span />}
          {page < lastPage ? <Link href={href(status, page + 1)} className="text-primary underline">{m.next}</Link> : null}
        </nav>
      ) : null}
    </>
  );
}

function AdRow({ ad, locale, t, boost }: { ad: MyListing; locale: Locale; t: Dictionary; boost?: string }) {
  const m = t.account.myAds;
  const decision = [...ad.history].reverse().find((change) => change.status === "returned" || change.status === "removed");
  const stopped = (ad.status === "returned" || ad.status === "removed") && decision;

  return (
    <Card className="space-y-3">
      <div className="flex gap-3">
        {ad.cover_url ? (
          // A link from the API or the storage: not for Next.js's image optimiser.
          // eslint-disable-next-line @next/next/no-img-element
          <img src={ad.cover_url} alt="" width={96} height={72} loading="lazy" className="h-18 w-24 shrink-0 rounded-lg object-cover" />
        ) : null}
        <div className="min-w-0 space-y-1">
          <Link href={localePath(locale, `/account/ads/${ad.id}`)} className="font-semibold text-primary underline">
            {ad.title}
          </Link>
          {ad.price ? <p className="font-bold">{formatPriceFor({ ...ad.price, period: ad.price_period }, locale, t.ad.per)}</p> : null}
          <p className="text-sm text-muted">
            {m.statuses[ad.status as Tab] ?? ad.status}
            {ad.status === "live" && ad.expires_at ? ` · ${fill(m.daysLeft, { days: daysLeft(ad.expires_at) })}` : ""}
            {ad.held ? ` · ${m.held}` : ""}
            {ad.reserved ? ` · ${m.reservedTag}` : ""}
            {ad.auto_renew && ad.status === "live" ? ` · ${m.autoRenewTag}` : ""}
          </p>
          {stopped ? (
            <p className="text-sm">
              {decision.rule_code}
              {decision.rule ? ` · ${decision.rule.title}` : ""}
            </p>
          ) : null}
          {ad.status === "live" && !ad.held ? (
            <Link href={adPath(locale, ad.slug, ad.id)} className="text-sm text-primary underline">
              {m.view}
            </Link>
          ) : null}
        </div>
      </div>
      {/* Every seller's figures (K-4-16), once the ad has been on the site. */}
      {ad.published_at ? <AdFigures stats={ad.stats} t={m.figures} /> : null}
      <MyAdActions locale={locale} listing={ad} t={{ ...m, network: t.errors.network, unknown: t.errors.unknown }} compact boost={boost} />
    </Card>
  );
}
