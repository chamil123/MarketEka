import type { Locale } from "@/i18n/config";
import { localePath } from "@/i18n/paths";
import type { SearchFilter, SearchSort } from "@/lib/api/search";

/**
 * The address of a results page (K-3-06, K-3-07, K-3-14, 09 §3). Every filter is in it, so a
 * search can be linked, shared and opened without scripts. One page, one address:
 *
 *   /en/ads?q=axio&sort=newest                       all ads, with words or an order
 *   /en/ads/colombo                                  ads in a place (province, district or town)
 *   /en/ads/sri-lanka/cars                           a category in all of Sri Lanka
 *   /en/ads/kandy/cars/toyota/toyota_axio            a category's item (brand, then model) in a place
 *   /en/ads/kandy/cars?fuel=hybrid,petrol            any other filter is in the query
 *
 * Which fields are a category's item comes from the API (`path_fields`), kept in the address
 * under PATH_FIELDS once the answer is in: nothing here names a field. A brand or model is in the
 * path only with one value; with several it is a filter like any other.
 */
export type Address = Record<string, string>;

/** What a results page's path holds: `/ads/{place}/{category}/{item…}`. */
export type Route = { place?: string; category?: string; item?: string[] };

/** The path segment of all of Sri Lanka, in place of a place (one market, 10 §17) [A]. */
export const COUNTRY = "sri-lanka";

/**
 * The address's own note of its category's item fields ("vehicle_brand,vehicle_model"). Never a
 * query parameter (those start with a letter), never sent to the API.
 */
export const PATH_FIELDS = "~path";

/** Parameters that are not filters of a category's form: clearing the filters keeps them. */
const KEPT = ["q", "category", "place", "sort", PATH_FIELDS];
const WHOLE_NUMBERS = ["price_min", "price_max", "page"];
const MAX_PARAMETERS = 40;
const MAX_LENGTH = 400;

/** A place's or a category's slug, as the API makes them. */
export function isSlug(value: string): boolean {
  return /^[a-z0-9][a-z0-9-]{0,95}$/.test(value);
}

/**
 * The page's address as plain text values: the path's place and category, then the query. A
 * repeated parameter keeps its first value, values are trimmed, and empty ones are dropped (a
 * range form sends its empty boxes). Whole numbers that are not are dropped, so that a mistyped
 * address shows results rather than an error. A place comes only from the path.
 */
export function readAddress(query: Record<string, string | string[] | undefined>, route: Route = {}): Address {
  const address: Address = {};
  for (const key of Object.keys(query).sort().slice(0, MAX_PARAMETERS)) {
    const raw = query[key];
    const value = (Array.isArray(raw) ? raw[0] : raw)?.trim() ?? "";
    if (key === "place" || value === "" || value.length > MAX_LENGTH || !/^[a-z][a-z0-9_]{0,63}$/.test(key)) continue;
    if (WHOLE_NUMBERS.includes(key)) {
      const digits = value.replace(/[\s,]/g, "");
      if (!/^\d{1,11}$/.test(digits) || (key === "page" && Number(digits) < 2)) continue;
      address[key] = String(Number(digits));
      continue;
    }
    address[key] = value;
  }
  if (route.place) address.place = route.place;
  if (route.category) address.category = route.category;
  // The item's values, for the API (`item`), until its answer says which fields they are.
  if (route.item && route.item.length > 0) address.item = route.item.join(",");
  return address;
}

/**
 * The address once the API has said its category's item fields: they are noted in it, and the
 * path's item values become those fields' values.
 */
export function withPathFields(address: Address, fields: string[]): Address {
  const { item, [PATH_FIELDS]: _old, ...rest } = address;
  const next: Address = { ...rest };
  const values = (item ?? "").split(",").filter(Boolean);
  fields.forEach((field, i) => {
    if (values[i]) next[field] = values[i];
  });
  if (fields.length > 0) next[PATH_FIELDS] = fields.join(",");
  return next;
}

/** The item fields in the path: the noted fields in order, while each has one value. */
export function itemOf(address: Address): [string, string][] {
  return pathItem(address);
}

function pathItem(address: Address): [string, string][] {
  if (!address.category) return [];
  const used: [string, string][] = [];
  for (const field of (address[PATH_FIELDS] ?? "").split(",").filter(Boolean)) {
    const value = address[field];
    if (!value || value.includes(",")) break;
    used.push([field, value]);
  }
  return used;
}

/** The keys of the address that its path holds, or that are never sent. */
function inPath(address: Address): string[] {
  return ["place", "category", "item", PATH_FIELDS, ...pathItem(address).map(([field]) => field)];
}

/** The path without the language: `/ads`, `/ads/colombo`, `/ads/sri-lanka/cars`, `/ads/kandy/cars/toyota`. */
export function searchSubPath(address: Address): string {
  if (!address.category) return address.place ? `/ads/${address.place}` : "/ads";
  const segments = [address.place ?? COUNTRY, address.category, ...pathItem(address).map(([, value]) => value)];
  return `/ads/${segments.map(encodeURIComponent).join("/")}`;
}

/** The path of the results page for this address, in one language. */
export function searchPath(locale: Locale, address: Address): string {
  return localePath(locale, searchSubPath(address));
}

/** The parameters that go in the query string, sorted: one search, one address, one cached answer. */
function queryOf(address: Address): [string, string][] {
  const path = inPath(address);
  return Object.entries(address)
    .filter(([key]) => !path.includes(key))
    .sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0));
}

/**
 * The page a search engine should keep for this address (12 §3.3): its path alone, without words,
 * other filters, order or page. Brand and model are kept when they are in the path.
 */
export function canonicalAddress(address: Address): Address {
  const canonical: Address = {};
  if (address.place) canonical.place = address.place;
  if (address.category) canonical.category = address.category;
  if (address[PATH_FIELDS]) canonical[PATH_FIELDS] = address[PATH_FIELDS];
  for (const [field, value] of pathItem(address)) canonical[field] = value;
  return canonical;
}

/** The address is its own canonical page: nothing but what its path holds. */
export function isCanonical(address: Address): boolean {
  const canonical = canonicalAddress(address);
  return Object.keys(address).every((key) => key in canonical);
}

/**
 * A results page as it is saved (K-4-12): the parameters it sent to the API, and its address on
 * the site without the language, each without the page or the order.
 */
export function savedSearchOf(sent: Address, here: Address): { address: Address; path: string } {
  const without = (address: Address, keys: string[]): Address => Object.fromEntries(Object.entries(address).filter(([key]) => !keys.includes(key)));
  // The page keeps its note of the item fields, so brand and model stay in its path.
  const page = without(here, ["page", "sort"]);
  const text = new URLSearchParams(queryOf(page)).toString().replaceAll("%2C", ",");
  return { address: without(sent, ["page", "sort", PATH_FIELDS]), path: `${searchSubPath(page)}${text ? `?${text}` : ""}` };
}

/** The address of the results page with this query, in one language. */
export function searchHref(locale: Locale, address: Address): string {
  // Commas separate a filter's values and are safe in a query string: keep them readable.
  const text = new URLSearchParams(queryOf(address)).toString().replaceAll("%2C", ",");
  return `${searchPath(locale, address)}${text ? `?${text}` : ""}`;
}

/** The parameters a filter writes: its key, or its bounds and unit. */
export function parametersOf(filter: Pick<SearchFilter, "key" | "kind">): string[] {
  return filter.kind === "range" ? [`${filter.key}_min`, `${filter.key}_max`, `${filter.key}_unit`] : [filter.key];
}

function without(address: Address, keys: string[]): Address {
  return Object.fromEntries(Object.entries(address).filter(([key]) => !keys.includes(key) && key !== "page"));
}

/** Filters that depend on this one, and on those: a model without its brand means nothing. */
function dependants(filters: SearchFilter[], key: string): string[] {
  return filters.filter((filter) => filter.depends_on === key).flatMap((filter) => [...parametersOf(filter), ...dependants(filters, filter.key)]);
}

/**
 * The address with one value of a filter chosen, or taken off if it was. A filter of several
 * values keeps the others; one of a single value replaces it. Any change goes back to page 1,
 * and taking a value off takes off what depended on the filter.
 */
export function toggleValue(address: Address, filters: SearchFilter[], filter: SearchFilter, value: string): Address {
  const chosen = (address[filter.key] ?? "").split(",").filter(Boolean);
  const on = chosen.includes(value);
  const next = filter.multiple ? (on ? chosen.filter((v) => v !== value) : [...chosen, value]) : on ? [] : [value];

  const rest = without(address, on ? [filter.key, ...dependants(filters, filter.key)] : [filter.key]);
  return next.length > 0 ? { ...rest, [filter.key]: next.join(",") } : rest;
}

/** The address with a yes/no filter switched. */
export function toggleYes(address: Address, filter: SearchFilter): Address {
  const rest = without(address, [filter.key]);
  return filter.selected ? rest : { ...rest, [filter.key]: "1" };
}

/** The address without one filter (and what depended on it). */
export function clearFilter(address: Address, filters: SearchFilter[], filter: SearchFilter): Address {
  return without(address, [...parametersOf(filter), ...dependants(filters, filter.key)]);
}

/** The address with every filter taken off: the words, the category and the place stay. */
export function clearFilters(address: Address): Address {
  return Object.fromEntries(Object.entries(address).filter(([key]) => KEPT.includes(key)));
}

/**
 * The address in another category, or in none: the words and the place stay; the filters go,
 * because they belong to the form of the category that is left.
 */
export function inCategory(address: Address, slug: string | null): Address {
  // Another category has other item fields: they are learnt again from its answer.
  const { category: _left, [PATH_FIELDS]: _fields, ...rest } = clearFilters(address);
  return slug === null ? rest : { ...rest, category: slug };
}

/**
 * The address in another place, or in all of Sri Lanka: the words, the category and its filters
 * stay, since a place changes none of them. A distance around the place that is left goes with it
 * (K-5-14).
 */
export function inPlace(address: Address, slug: string | null): Address {
  const { place: _left, ...rest } = without(address, ["radius"]);
  return slug === null ? rest : { ...rest, place: slug };
}

/**
 * The address with the towns within this many kilometres of its town too (K-5-14), or with the
 * town alone (null), back on page 1. The API says which distances can be chosen.
 */
export function withRadius(address: Address, km: number | null): Address {
  const rest = without(address, ["radius"]);
  return km === null ? rest : { ...rest, radius: String(km) };
}

/**
 * What a range form must carry so that applying it keeps the rest of the search: every parameter
 * of the query except its own and the page. The form is sent to `searchPath()`, which holds the
 * place and the category.
 */
export function carried(address: Address, filter: Pick<SearchFilter, "key" | "kind">): [string, string][] {
  return queryOf(without(address, parametersOf(filter)));
}

/**
 * The address in another order (K-3-08), back on page 1. The best match is the default and is
 * left out of the address, so that one search has one address.
 */
export function withSort(address: Address, sort: SearchSort): Address {
  const rest = without(address, ["sort"]);
  return sort === "relevance" ? rest : { ...rest, sort };
}

/** The address on another page of the same results; page 1 is left out. */
export function withPage(address: Address, page: number): Address {
  const rest = without(address, []);
  return page > 1 ? { ...rest, page: String(page) } : rest;
}

/** The address with other words, or none: the category, place, filters and order stay (K-3-10). */
export function withWords(address: Address, words: string): Address {
  const { q: _left, ...rest } = without(address, []);
  return words === "" ? rest : { ...rest, q: words };
}

/** How many filters are chosen. */
export function chosenCount(filters: SearchFilter[]): number {
  return filters.filter((filter) => filter.selected).length;
}
