import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import type { Ad } from "@/lib/api/ads";
import type { SearchData } from "@/lib/api/search";
import { itemOf, PATH_FIELDS, searchPath, type Address } from "@/lib/search/address";

/**
 * One step of a breadcrumb (K-3-15): drawn on the page (Breadcrumbs) and written as
 * BreadcrumbList from the same list, so the structured data says what the page shows (12 §3.2).
 * The last step is the page itself.
 */
export type Crumb = { name: string; href: string };

/**
 * A results page's trail: home, the category and the one above it (all of Sri Lanka), the place,
 * then the brand and model of the path. "Home › Vehicles › Cars › Kandy › Toyota › Axio".
 */
export function searchCrumbs(t: Pick<Dictionary, "nav">, locale: Locale, data: Pick<SearchData, "category" | "place" | "filters">, address: Address): Crumb[] {
  const crumbs: Crumb[] = [{ name: t.nav.home, href: localePath(locale, "") }];
  const { category, place } = data;
  if (!category && !place) return [...crumbs, { name: t.nav.search, href: searchPath(locale, {}) }];

  for (const step of category?.trail ?? []) crumbs.push({ name: step.name, href: searchPath(locale, { category: step.slug }) });
  const here: Address = { ...(place ? { place: place.slug } : {}), ...(category ? { category: category.slug } : {}) };
  if (place) crumbs.push({ name: place.name, href: searchPath(locale, here) });

  let item: Address = { ...here, ...(address[PATH_FIELDS] ? { [PATH_FIELDS]: address[PATH_FIELDS] } : {}) };
  for (const [field, value] of itemOf(address)) {
    item = { ...item, [field]: value };
    const label = data.filters.find((f) => f.key === field)?.options.find((o) => o.value === value)?.label ?? value;
    crumbs.push({ name: label, href: searchPath(locale, item) });
  }
  return crumbs;
}

/** An ad's trail: home, its category and the one above it, then the ad. "Home › Vehicles › Cars › Toyota Axio 2017". */
export function adCrumbs(t: Pick<Dictionary, "nav">, locale: Locale, ad: Pick<Ad, "title" | "category">, adHref: string): Crumb[] {
  return [
    { name: t.nav.home, href: localePath(locale, "") },
    ...ad.category.trail.map((step) => ({ name: step.name, href: searchPath(locale, { category: step.slug }) })),
    { name: ad.title, href: adHref },
  ];
}

/** BreadcrumbList (12 §3.2): absolute links on every step but the last, which is the page. */
export function breadcrumbJsonLd(crumbs: Crumb[], site: string): Record<string, unknown> {
  return {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    itemListElement: crumbs.map((crumb, i) => ({
      "@type": "ListItem",
      position: i + 1,
      name: crumb.name,
      ...(i < crumbs.length - 1 ? { item: site + crumb.href } : {}),
    })),
  };
}
