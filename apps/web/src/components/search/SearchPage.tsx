import type { Metadata } from "next";
import { viewEvent } from "@/lib/analytics/events";
import type { Locale } from "@/i18n/config";
import { notFound } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import Link from "next/link";
import { AdCard } from "@/components/search/AdCard";
import { FilterSheet } from "@/components/search/FilterSheet";
import { RememberSearch } from "@/components/search/RecentSearches";
import { SearchBox } from "@/components/search/SearchBox";
import { JsonLd } from "@/components/seo/JsonLd";
import { Breadcrumbs } from "@/components/shell/Breadcrumbs";
import { Filters } from "@/components/search/Filters";
import { SortLinks } from "@/components/search/SortLinks";
import { Banner } from "@/components/ui/Banner";
import { buttonClass } from "@/components/ui/Button";
import { Icon } from "@/components/ui/Icon";
import { PageIcon } from "@/components/ui/PageIcon";
import { EmptyState, Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount } from "@/i18n/format";
import { alternatesFor } from "@/i18n/metadata";
import { getFeatured, getSearch, type SearchHint, type SearchRelax } from "@/lib/api/search";
import { PaidRow } from "@/components/search/PaidRow";
import { canonicalAddress, chosenCount, clearFilters, COUNTRY, inCategory, inPlace, isCanonical, isSlug, readAddress, savedSearchOf, searchHref, searchSubPath, withPage, withPathFields, withWords, type Address, type Route } from "@/lib/search/address";
import { itemLabel, searchHeading, THIN_PAGE_ADS } from "@/lib/search/heading";
import { subPath } from "@/lib/search/recent";
import { suggestionHref } from "@/lib/search/suggest";
import { siteUrl } from "@/lib/ads/structured";
import { SaveSearchButton } from "@/components/savedSearches/SaveSearchButton";
import { breadcrumbJsonLd, searchCrumbs } from "@/lib/seo/crumbs";
import { itemListJsonLd } from "@/lib/seo/structured";

type Params = Promise<{ lang: string; location?: string; category?: string; item?: string[] }>;
type Query = Promise<Record<string, string | string[] | undefined>>;

/** An item's path part, as the catalogue writes its choices ("toyota", "toyota_axio"). */
const ITEM = /^[a-z0-9][a-z0-9_-]{0,95}$/;

/**
 * What a results page's path holds, or null when it cannot be one: a place, or all of Sri Lanka
 * (COUNTRY) before a category; a category; then at most two item parts (brand, model).
 */
function routeOf(location?: string, category?: string, item?: string[]): Route | null {
  if ((location !== undefined && !isSlug(location)) || (category !== undefined && !isSlug(category))) return null;
  if (item !== undefined && (item.length === 0 || item.length > 2 || !item.every((part) => ITEM.test(part)))) return null;
  return {
    ...(location && location !== COUNTRY ? { place: location } : {}),
    ...(category ? { category } : {}),
    ...(item ? { item } : {}),
  };
}

/**
 * The metadata of every results page (K-3-14, 12 §3.3, §3.5):
 *
 *   - the title names what is found and how many: "Toyota Axio in Kandy — 84 ads";
 *   - the canonical address is the page's path alone (canonicalAddress): words, other filters,
 *     the order and the page point to it; each language is canonical to itself, with hreflang;
 *   - only a page that is its own canonical and holds at least THIN_PAGE_ADS ads is indexed;
 *     the others are "noindex, follow".
 */
export async function searchMetadata(params: Params, searchParams: Query): Promise<Metadata> {
  const { lang, location, category, item } = await params;
  if (!isLocale(lang)) return {};
  const t = getDictionary(lang);
  const route = routeOf(location, category, item);
  const address = route ? readAddress(await searchParams, route) : null;
  const answer = address ? await getSearch(lang, address) : ({ status: "missing" } as const);
  if (answer.status !== "ok" || !address) {
    return { title: answer.status === "missing" ? t.notFound.title : t.nav.search, robots: { index: false, follow: true } };
  }

  const { data } = answer;
  const here = withPathFields(address, data.path_fields);
  const found = data.total === 1 ? t.search.foundOne : fill(t.search.found, { count: formatCount(data.total) });
  const index = isCanonical(here) && data.total >= THIN_PAGE_ADS;

  return {
    title: `${searchHeading(t, data, itemLabel(data, here))} — ${found}`,
    alternates: alternatesFor(lang, searchSubPath(canonicalAddress(here))),
    ...(index ? {} : { robots: { index: false, follow: true } }),
  };
}

/**
 * A results page (K-3-06 to K-3-10): its heading, how many ads match, the filters (a side panel
 * on wide screens, a sheet on phones), the order, and the ads as cards, a page at a time. When
 * the words were corrected it says so; when nothing is found it says what to leave out, with how
 * many ads that finds. Shared by /ads, /ads/{location}, /ads/{location}/{category} and
 * /ads/{location}/{category}/{brand}/{model} (K-3-14); the address is read at request time, so
 * everything sits inside Suspense.
 */
export function SearchPage({ params, searchParams, loading }: { params: Params; searchParams: Query; loading?: string }) {
  return (
    <section className="space-y-5 md:space-y-6">
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            {loading ? <span className="sr-only">{loading}</span> : null}
            <Skeleton className="h-8 w-1/2" />
            <Skeleton className="h-6 w-40" />
            <Skeleton className="h-40" />
          </div>
        }
      >
        <Results params={params} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

/** What to leave out to find ads, each a link with its count (09 §5.2). */
export function Relax({ locale, t, address, options }: { locale: Locale; t: Dictionary["search"]; address: Address; options: SearchRelax[] }) {
  const href: Record<SearchRelax["kind"], Address> = {
    words: withWords(address, ""),
    filters: clearFilters(address),
    place: inPlace(address, null),
    category: inCategory(address, null),
  };

  return (
    <div className="space-y-2 text-left text-fg">
      <p>{t.relax.title}</p>
      <ul className="space-y-1">
        {options.map((option) => (
          <li key={option.kind}>
            <Link href={searchHref(locale, href[option.kind])} rel="nofollow" className="inline-flex min-h-11 items-center text-primary underline">
              {fill(t.relax[option.kind], { count: formatCount(option.count), words: address.q ?? "" })}
            </Link>
          </li>
        ))}
      </ul>
    </div>
  );
}

/**
 * The item the words name, in its category with its filters chosen (K-3-09, 10 §7 "category
 * hinting"): "Looking for Toyota Axio in Vehicles › Cars? 12 ads".
 */
export function Hint({ locale, t, address, hint }: { locale: Locale; t: Dictionary["search"]; address: Address; hint: SearchHint }) {
  return (
    <p className="rounded-xl border border-primary/30 bg-primary-soft px-4 py-3">
      <Link href={suggestionHref(locale, address, hint.target)} className="font-semibold text-primary underline">
        {fill(t.hint, { what: hint.label, where: hint.context.join(" › ") })}
      </Link>{" "}
      <span className="text-sm text-muted">{hint.count === 1 ? t.foundOne : fill(t.found, { count: formatCount(hint.count) })}</span>
    </p>
  );
}

/** The pages of the results: previous, where you are, next. Links, so they work without scripts. */
export function Pages({ locale, t, address, page, last }: { locale: Locale; t: Dictionary["search"]; address: Address; page: number; last: number }) {
  return (
    <nav aria-label={t.pages} className="flex items-center justify-between gap-3 border-t border-line pt-5">
      {page > 1 ? (
        <Link href={searchHref(locale, withPage(address, page - 1))} rel="prev nofollow" className={buttonClass({ variant: "secondary" })}>
          <Icon name="chevronLeft" className="size-4" />
          {t.previous}
        </Link>
      ) : (
        <span />
      )}
      <p className="text-sm text-muted tabular-nums" aria-current="page">
        {fill(t.page, { page, pages: last })}
      </p>
      {page < last ? (
        <Link href={searchHref(locale, withPage(address, page + 1))} rel="next nofollow" className={buttonClass({ variant: "secondary" })}>
          {t.next}
          <Icon name="chevronRight" className="size-4" />
        </Link>
      ) : (
        <span />
      )}
    </nav>
  );
}

async function Results({ params, searchParams }: { params: Params; searchParams: Query }) {
  const { lang, location, category, item } = await params;
  if (!isLocale(lang)) notFound();
  const route = routeOf(location, category, item);
  if (!route) notFound();

  const t = getDictionary(lang);
  const s = t.search;
  const address = readAddress(await searchParams, route);
  // A category's first page without words has its Featured row (K-6-06).
  const browsing = Boolean(address.category) && !address.q && (address.page ?? "1") === "1";
  const [answer, featured] = await Promise.all([getSearch(lang, address), browsing && address.category ? getFeatured(lang, address.category) : Promise.resolve([])]);

  if (answer.status === "missing") notFound();
  if (answer.status !== "ok") {
    return (
      <>
        <h1 className="text-2xl font-bold">{t.nav.search}</h1>
        <Banner tone="caution" role="alert">
          {s.unavailable}
        </Banner>
      </>
    );
  }

  const { data } = answer;
  // After a correction, every link carries the corrected words, so it does not correct again. The
  // item fields the answer names put brand and model in the links' paths (K-3-14).
  const here: Address = withPathFields(data.corrected ? withWords(address, data.corrected.to) : address, data.path_fields);
  const heading = searchHeading(t, data, itemLabel(data, here));
  const crumbs = searchCrumbs(t, lang, data, here);
  const site = siteUrl();
  const found = data.total === 1 ? s.foundOne : fill(s.found, { count: formatCount(data.total) });
  const chosen = chosenCount(data.filters);
  // Rendered for this request (the cards say how long ago each ad was posted), so the time is today's.
  await connection();
  const now = new Date();

  return (
    <>
      <div className="space-y-1">
        <Breadcrumbs crumbs={crumbs} label={t.common.breadcrumb} />
        <h1 className="text-2xl font-bold md:text-3xl">{heading}</h1>
      </div>
      <JsonLd data={[breadcrumbJsonLd(crumbs, site), ...(data.ads.length > 0 ? [itemListJsonLd(data.ads, lang, site, (data.page - 1) * data.per_page + 1)] : [])]} />
      <SearchBox locale={lang} t={s} address={here} />
      {data.total > 0 && (here.q || here.category || here.place) ? (
        <RememberSearch
          locale={lang}
          search={{ path: subPath(searchHref(lang, withPage(here, 1))), label: here.q ? `${heading}: “${here.q}”` : heading }}
        />
      ) : null}
      <div className="lg:grid lg:grid-cols-[17rem_minmax(0,1fr)] lg:items-start lg:gap-8">
        <aside className="hidden rounded-xl border border-line bg-bg p-4 shadow-card lg:block" aria-labelledby="filters-heading">
          <h2 id="filters-heading" className="mb-4 flex items-center gap-2 text-lg font-bold">
            <PageIcon name="sliders" className="size-5 text-primary" />
            {s.filters}
          </h2>
          <Filters locale={lang} t={s} address={here} search={data} idPrefix="side" />
        </aside>

        <div className="space-y-4">
          <div className="flex min-h-11 flex-wrap items-center justify-between gap-3">
            {/* A heading, so that the cards' h3 follow an h2 on phones too, where the filters' h2 is hidden. */}
            <h2 className="text-lg font-bold tabular-nums">
              <span role="status">{found}</span>
            </h2>
            {/* ♡ Save search (09 §5.2, K-4-12): this page, without its page number or order. */}
            <SaveSearchButton locale={lang} {...savedSearchOf(address, here)} t={{ save: t.savedSearches.save, saved: t.savedSearches.saved, savedNote: t.savedSearches.savedNote, title: t.savedSearches.title, unknown: t.errors.unknown }} />
            <div className="lg:hidden">
              <FilterSheet
                label={chosen > 0 ? fill(s.filtersChosen, { count: chosen }) : s.filters}
                icon={<PageIcon name="sliders" />}
                title={s.filters}
                closeLabel={t.common.close}
                doneLabel={found}
              >
                <Filters locale={lang} t={s} address={here} search={data} idPrefix="sheet" />
              </FilterSheet>
            </div>
          </div>

          {data.limited ? (
            <Banner tone="caution" role="status">
              {s.limited}
            </Banner>
          ) : null}

          {data.corrected ? (
            <Banner tone="info">
              <p className="font-semibold">{fill(s.showingFor, { words: data.corrected.to })}</p>
              <p>{fill(s.noneFor, { words: data.corrected.from })}</p>
            </Banner>
          ) : null}

          {data.hint ? <Hint locale={lang} t={s} address={here} hint={data.hint} /> : null}

          {data.total > 1 ? <SortLinks locale={lang} t={s} address={here} current={data.sort} /> : null}

          {/* Counted once a page is shown (K-4-25): how many results, never the words. */}
          <span
            hidden
            {...viewEvent("search.results", {
              results: data.total,
              page: data.page,
              words: Boolean(here.q),
              filters: chosen,
              ...(here.category ? { category: here.category } : {}),
              sort: data.sort,
            })}
          />

          {/* Paid placements (K-6-06, BR8): in their own labelled rows above the ads found, never among them. */}
          <PaidRow id="top-ads" title={s.topAds} note={t.ad.paidNote} label={t.ad.topAd} ads={data.top} locale={lang} t={t} now={now} layout="list" />
          <PaidRow id="featured-ads" title={t.home.featured} note={t.ad.paidNote} label={t.ad.featured} ads={featured} locale={lang} t={t} now={now} layout="list" />

          {/* One column on phones, fixed, so that a long word in a card cannot widen the page. */}
          {data.ads.length > 0 ? (
            <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-3">
              {data.ads.map((ad, i) => (
                <li key={ad.id}>
                  <AdCard ad={ad} locale={lang} t={t} now={now} priority={i < 2} result={{ position: (data.page - 1) * data.per_page + i + 1, page: data.page }} />
                </li>
              ))}
            </ul>
          ) : data.total === 0 ? (
            <EmptyState icon="search" title={s.none}>
              {data.relax.length > 0 ? <Relax locale={lang} t={s} address={here} options={data.relax} /> : null}
            </EmptyState>
          ) : null}

          {data.last_page > 1 ? <Pages locale={lang} t={s} address={here} page={data.page} last={data.last_page} /> : null}
        </div>
      </div>
    </>
  );
}
