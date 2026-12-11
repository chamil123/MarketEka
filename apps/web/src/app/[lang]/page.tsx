import type { Metadata } from "next";
import Link from "next/link";
import { connection } from "next/server";
import { Suspense } from "react";
import { CategoryChips, type HomeCategory } from "@/components/home/CategoryChips";
import { HeroBubbles } from "@/components/home/HeroBubbles";
import { SafetyLine } from "@/components/home/SafetyLine";
import { AdCard } from "@/components/search/AdCard";
import { ContinueSearch } from "@/components/search/RecentSearches";
import { SearchBox } from "@/components/search/SearchBox";
import { JsonLd } from "@/components/seo/JsonLd";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { EmptyState, Skeleton } from "@/components/ui/Feedback";
import { Icon } from "@/components/ui/Icon";
import { PageIcon } from "@/components/ui/PageIcon";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { drawingFor, getCategoryIcons } from "@/lib/api/categoryIcons";
import { getCategoryTree } from "@/lib/api/posting";
import { getSafetyOfTheDay } from "@/lib/api/safety";
import { getFeatured, getSearch } from "@/lib/api/search";
import { PaidRow } from "@/components/search/PaidRow";
import { searchHref } from "@/lib/search/address";
import { siteUrl } from "@/lib/ads/structured";
import { siteJsonLd } from "@/lib/seo/structured";

export async function generateMetadata({ params }: PageProps<"/[lang]">): Promise<Metadata> {
  return pageMetadata(params, "", () => undefined);
}

/** New ads on the home page: two columns on a phone, four rows. */
const NEW_ADS = 8;

/**
 * The home page (K-3-11, 09 §5.1), in this order: the search box on a warm band, the categories with how many
 * ads each has, "continue" with the buyer's last search (kept on their device), the newest ads,
 * and one safety line (a kind of ad's advice, another each day). No banner carousel. The categories and the ads are the same for everyone,
 * from a cache of about a minute; only "continue" is the visitor's own, read in the browser.
 */
export default async function Home({ params }: PageProps<"/[lang]">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <div className="space-y-5 md:space-y-6">
      {/* The search first, on the warm band under the top bar: what most visitors came to do (09 §5.1, D23, D24). */}
      <section data-hero aria-labelledby="home-title" className="hero-band relative -mt-6 ml-[calc(50%-50vw)] w-screen text-on-hero md:-mt-8">
        <Suspense fallback={null}>
          <HeroBubbles />
        </Suspense>
        <div className="relative mx-auto max-w-4xl px-4 pt-9 pb-10 text-center md:pt-14 md:pb-16">
          <p className="hero-eyebrow text-xs font-bold text-on-panel md:text-sm">{t.home.eyebrow}</p>
          <h1 id="home-title" className="hero-title mt-3 text-[1.75rem] leading-tight font-extrabold text-balance md:text-4xl lg:text-5xl lg:leading-[1.1]">
            {t.tagline}
          </h1>
          <div className="mx-auto mt-6 max-w-3xl text-start md:mt-8">
            <SearchBox locale={lang} t={t.search} address={{}} hero />
          </div>
          <div className="mt-5 flex flex-wrap items-center justify-center gap-x-6 gap-y-3 md:mt-6">
            <Link
              href={searchHref(lang, {})}
              className="group inline-flex min-h-11 items-center gap-1.5 font-semibold underline decoration-on-hero/40 underline-offset-4 hover:decoration-on-hero"
            >
              {t.home.browseAll}
              <PageIcon name="arrowRight" className="size-4 transition-transform duration-150 group-hover:translate-x-0.5" />
            </Link>
            <Link
              href={localePath(lang, "/post")}
              className="inline-flex min-h-11 items-center gap-2 rounded-xl border-2 border-on-hero/80 px-5 font-semibold transition-colors duration-150 hover:bg-on-hero/10"
            >
              <Icon name="plus" className="size-5" />
              {t.home.postFree}
            </Link>
          </div>
        </div>
      </section>

      <ContinueSearch locale={lang} text={t.home.continue} />

      <Suspense fallback={<Loading t={t} />}>
        <Listings locale={lang} t={t} />
      </Suspense>

      <JsonLd data={siteJsonLd(t.brand, lang, siteUrl())} />

      <Suspense fallback={<SafetyLine locale={lang} t={t} />}>
        <SafetyOfTheDay locale={lang} t={t} />
      </Suspense>
    </div>
  );
}

/** Today's safety advice, from the safety centre; the page's own line when the API has none. */
async function SafetyOfTheDay({ locale, t }: { locale: Locale; t: Dictionary }) {
  return <SafetyLine locale={locale} t={t} topic={await getSafetyOfTheDay(locale)} />;
}


function Loading({ t }: { t: Dictionary }) {
  return (
    <div className="space-y-4" aria-busy="true">
      <span className="sr-only">{t.common.loading}</span>
      <Skeleton className="h-7 w-48" />
      <div className="grid grid-cols-2 gap-3 pt-6 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6">
        <Skeleton className="h-28" />
        <Skeleton className="h-28" />
        <Skeleton className="hidden h-28 sm:block" />
        <Skeleton className="hidden h-28 md:block" />
        <Skeleton className="hidden h-28 lg:block" />
        <Skeleton className="hidden h-28 lg:block" />
      </div>
      <Skeleton className="h-7 w-32" />
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-4">
        <Skeleton className="h-64" />
        <Skeleton className="h-64" />
      </div>
    </div>
  );
}

/**
 * The categories and the newest ads, from one search (newest first). Rendered for each request,
 * after `connection()`, because the cards say how long ago each ad was posted.
 */
async function Listings({ locale, t }: { locale: Locale; t: Dictionary }) {
  await connection();
  const [answer, tree, icons, featured] = await Promise.all([getSearch(locale, { sort: "newest" }), getCategoryTree(locale), getCategoryIcons(), getFeatured(locale)]);
  const now = new Date();

  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.search.unavailable}
      </Banner>
    );
  }
  const { data } = answer;
  // Every open category, in the catalogue's order, with how many ads it has where it has any;
  // without the tree, those the search found, the busiest first.
  const found = new Map(data.categories.map((c) => [c.slug, c.count]));
  const categories: HomeCategory[] =
    tree.length > 0
      ? tree.map((c) => ({ slug: c.slug, name: c.name, count: found.get(c.slug) ?? null, drawing: drawingFor(icons, c.icon) }))
      : data.categories.map((c) => ({ slug: c.slug, name: c.name, count: c.count, drawing: drawingFor(icons, c.icon) }));
  const ads = data.ads.slice(0, NEW_ADS);

  return (
    <>
      {categories.length > 0 ? (
        <section aria-labelledby="home-categories">
          {/* The cards say what they are: the heading is for screen readers only (owner's choice, 8 Dec 2026). */}
          <h2 id="home-categories" className="sr-only">
            {t.home.categories}
          </h2>
          <CategoryChips locale={locale} t={t} categories={categories} />
        </section>
      ) : null}

      {/* Paid placements (K-6-06, BR8): a labelled row of their own, above the newest ads. */}
      <div className="pt-4 md:pt-6">
        <PaidRow id="home-featured" title={t.home.featured} note={t.ad.paidNote} label={t.ad.featured} ads={featured} locale={locale} t={t} now={now} />
      </div>

      <section className="space-y-4 pt-4 md:pt-6" aria-labelledby="home-new">
        {/* In Tamil the title and "See all" are too long for one line on a phone: "See all" then
            goes under the title, still at the right. */}
        <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
          <h2 id="home-new" className="font-heading text-xl font-bold md:text-2xl">
            {t.home.newAds}
          </h2>
          {ads.length > 0 ? (
            <Link href={searchHref(locale, { sort: "newest" })} className="group ms-auto inline-flex min-h-11 items-center gap-1.5 rounded-xl px-2 font-semibold text-primary hover:underline">
              {t.home.seeAll}
              <PageIcon name="arrowRight" className="size-4 transition-transform duration-150 group-hover:translate-x-0.5" />
            </Link>
          ) : null}
        </div>
        {ads.length > 0 ? (
          <ul className="grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-4">
            {ads.map((ad, i) => (
              <li key={ad.id}>
                <AdCard ad={ad} locale={locale} t={t} now={now} layout="grid" priority={i < 2} />
              </li>
            ))}
          </ul>
        ) : (
          <EmptyState
            icon="plus"
            title={t.home.empty}
            action={
              <ButtonLink href={localePath(locale, "/post")}>
                <Icon name="plus" />
                {t.nav.post}
              </ButtonLink>
            }
          />
        )}
      </section>
    </>
  );
}
