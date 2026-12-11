import type { Locale } from "@/i18n/config";
import type { SearchSuggestion } from "@/lib/api/search";
import { searchHref, type Address } from "./address";

/**
 * Where a suggestion leads (K-3-09): its words, or its category with the filters it chooses
 * (Toyota Axio: `category=cars&vehicle_brand=toyota&vehicle_model=toyota_axio`). The place and the
 * order the buyer chose stay; the rest of the search is replaced, back on page 1.
 */
export function suggestionAddress(address: Address, target: SearchSuggestion["target"]): Address {
  const next: Address = {};
  if (address.place) next.place = address.place;
  if (address.sort) next.sort = address.sort;
  if (target.q) next.q = target.q;
  if (target.category) next.category = target.category;
  for (const [key, value] of Object.entries(target.filters)) next[key] = value;
  return next;
}

export function suggestionHref(locale: Locale, address: Address, target: SearchSuggestion["target"]): string {
  return searchHref(locale, suggestionAddress(address, target));
}

/**
 * The option a key moves to in a list of `count` suggestions: down from the input goes to the
 * first, past the last goes back to the input (-1), up from the input goes to the last.
 */
export function moveActive(active: number, step: 1 | -1, count: number): number {
  if (count === 0) return -1;
  const next = active + step;
  if (next < -1) return count - 1;
  if (next >= count) return -1;
  return next;
}
