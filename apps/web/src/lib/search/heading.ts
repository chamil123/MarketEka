import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import type { SearchData } from "@/lib/api/search";
import { itemOf, type Address } from "./address";

/** Below this many live ads a place page is not indexed (12 §3.3, "start: 5"). The full rules come with K-3-14. */
export const THIN_PAGE_ADS = 5;

/**
 * The heading and title of a results page: "Toyota Axio in Kandy", "Cars in Kandy", "Ads in
 * Kandy", "Toyota Axio", "Cars", or "Search" when nothing is chosen. `item` is the brand and model
 * of the page's path (itemLabel). The Sinhala and Tamil forms put the place first
 * ("මහනුවර ප්‍රදේශයේ කාර්").
 */
export function searchHeading(t: Pick<Dictionary, "search" | "nav">, data: Pick<SearchData, "category" | "place">, item = ""): string {
  const { category, place } = data;
  const what = item || category?.name;
  if (what && place) return fill(t.search.categoryIn, { category: what, place: place.name });
  if (place) return fill(t.search.adsIn, { place: place.name });
  return what ?? t.nav.search;
}

/** The brand and model in the page's path, as the filters name them in the page's language: "Toyota Axio". */
export function itemLabel(data: Pick<SearchData, "filters">, address: Address): string {
  return itemOf(address)
    .map(([field, value]) => data.filters.find((filter) => filter.key === field)?.options.find((option) => option.value === value)?.label ?? "")
    .filter(Boolean)
    .join(" ");
}
