import { cacheLife } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { paths } from "./schema";

export type SearchData = paths["/search"]["get"]["responses"][200]["content"]["application/json"]["data"];
export type SearchFilter = SearchData["filters"][number];
export type SearchOption = SearchFilter["options"][number];
export type SearchSort = SearchData["sort"];
export type SearchAdCard = SearchData["ads"][number];
export type SearchRelax = SearchData["relax"][number];
export type SearchHint = NonNullable<SearchData["hint"]>;
export type SearchSuggestion = paths["/search/suggest"]["get"]["responses"][200]["content"]["application/json"]["data"][number];

/** The orders a buyer can choose, the default first (K-3-08). */
export const SEARCH_SORTS = ["relevance", "newest", "price_asc", "price_desc"] as const satisfies readonly SearchSort[];

/** A search: answered, for a category or place that does not exist (404), or no answer. */
export type SearchAnswer = { status: "ok"; data: SearchData } | { status: "missing" } | { status: "unavailable" };

/**
 * The ads found and the filters to draw (GET /api/v1/search, K-3-06), in one language. `query` is
 * the page's address as read by `readAddress()`: the category's filters travel under their own
 * names, which only the API knows. The same for everyone, so it is cached: a minute for an
 * answer, seconds when there is none, or when it came from the database because the search engine
 * could not answer (`limited`, K-3-13), so that pages are whole again soon after the engine is.
 */
export async function getSearch(locale: Locale, query: Record<string, string>): Promise<SearchAnswer> {
  "use cache";

  let answer: SearchAnswer = { status: "unavailable" };
  try {
    const { data, response } = await publicApi(locale).GET("/search", {
      // Filters are named by the catalogue, not by the contract's fixed parameters.
      params: { query: query as Record<string, never> },
      signal: AbortSignal.timeout(4000),
    });
    if (data) answer = { status: "ok", data: data.data };
    else if (response.status === 404) answer = { status: "missing" };
  } catch {
    answer = { status: "unavailable" };
  }
  if (answer.status === "unavailable" || (answer.status === "ok" && answer.data.limited)) cacheLife("seconds");
  else cacheLife("minutes");

  return answer;
}

/**
 * Ads like one ad, for its page (GET /api/v1/ads/{id}/similar, K-3-12), in one language. The same
 * for everyone: cached for minutes, seconds when there is no answer. Empty when search cannot
 * answer: the ad page shows nothing in their place.
 */
export async function getSimilar(locale: Locale, id: string): Promise<SearchAdCard[]> {
  "use cache";

  let ads: SearchAdCard[] | null = null;
  try {
    const { data } = await publicApi(locale).GET("/ads/{id}/similar", { params: { path: { id } }, signal: AbortSignal.timeout(3000) });
    ads = data ? data.data : null;
  } catch {
    ads = null;
  }
  if (ads === null) cacheLife("seconds");
  else cacheLife("minutes");

  return ads ?? [];
}

/**
 * Featured ads for the labelled row of the home page or a category's page (GET /api/v1/featured,
 * K-6-06), in one language. Chosen at random by the API; cached for minutes, so the row changes
 * now and then. Empty when there are none or search cannot answer.
 */
export async function getFeatured(locale: Locale, category?: string): Promise<SearchAdCard[]> {
  "use cache";

  let ads: SearchAdCard[] | null = null;
  try {
    const { data } = await publicApi(locale).GET("/featured", { params: { query: category ? { category } : {} }, signal: AbortSignal.timeout(3000) });
    ads = data ? data.data : null;
  } catch {
    ads = null;
  }
  if (ads === null) cacheLife("seconds");
  else cacheLife("minutes");

  return ads ?? [];
}
