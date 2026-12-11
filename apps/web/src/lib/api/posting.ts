import { cacheLife } from "next/cache";
import { isApiError } from "./errors";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { components, operations } from "./schema";
import { serverApi } from "./server";

export type TopCategory = components["schemas"]["TopCategoryResource"];
export type Draft = components["schemas"]["DraftResource"];
export type AdType = components["schemas"]["AdType"];
export type CategoryForm = operations["v1.catalogue.categories.form"]["responses"][200]["content"]["application/json"]["data"];
export type Phone = operations["v1.identity.phones.index"]["responses"][200]["content"]["application/json"]["data"][number];
export type Quote = operations["v1.listings.posting.quote"]["responses"][200]["content"]["application/json"]["data"];
export type MyListing = components["schemas"]["MyListingResource"];

/**
 * A category's posting form in one language (GET /api/v1/categories/{slug}/form): the same for
 * everyone, cached for an hour. Null if the category is not open or the API cannot answer; that
 * answer is kept for minutes only.
 */
export async function getCategoryForm(slug: string, locale: Locale): Promise<CategoryForm | null> {
  "use cache";

  let form: CategoryForm | null = null;
  try {
    const { data } = await publicApi(locale).GET("/categories/{slug}/form", { params: { path: { slug } }, signal: AbortSignal.timeout(3000) });
    form = data ? data.data : null;
  } catch {
    form = null;
  }
  if (form) cacheLife("hours");
  else cacheLife("minutes");

  return form;
}

/** The member's verified numbers (GET /api/v1/me/phones). Reads cookies: call inside <Suspense>. */
export async function getPhones(locale: Locale): Promise<Phone[] | null> {
  const api = await serverApi(locale);

  try {
    const { data } = await api.GET("/me/phones", { signal: AbortSignal.timeout(5000) });
    return data ? data.data : null;
  } catch {
    return null;
  }
}

/** A member-only answer: the data, or why there is none. "paused": posting is switched off. */
export type MemberAnswer<T> = { status: "ok"; value: T } | { status: "guest" } | { status: "paused" } | { status: "missing" } | { status: "unavailable" };

/**
 * The category tree in one language (GET /api/v1/categories), for "or choose a category". The
 * same for everyone; cached for an hour. Empty if the API cannot answer, kept for minutes only.
 */
export async function getCategoryTree(locale: Locale): Promise<TopCategory[]> {
  "use cache";

  let tree: TopCategory[] = [];
  try {
    const { data } = await publicApi(locale).GET("/categories", { signal: AbortSignal.timeout(3000) });
    tree = data ? data.data : [];
  } catch {
    tree = [];
  }
  if (tree.length > 0) cacheLife("hours");
  else cacheLife("minutes");

  return tree;
}

/** The member's unfinished ads (GET /api/v1/posting/drafts). Reads cookies: call inside <Suspense>. */
export async function getDrafts(locale: Locale): Promise<MemberAnswer<Draft[]>> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/posting/drafts", { signal: AbortSignal.timeout(5000) });
    return data ? { status: "ok", value: data.data } : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}

/** One of the member's drafts (GET /api/v1/posting/drafts/{id}). Reads cookies: call inside <Suspense>. */
export async function getDraft(locale: Locale, id: string): Promise<MemberAnswer<Draft>> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/posting/drafts/{id}", { params: { path: { id } }, signal: AbortSignal.timeout(5000) });
    return data ? { status: "ok", value: data.data } : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}

/**
 * What posting a draft would mean now (GET /api/v1/posting/quote): free, until when, how it is
 * reviewed and how long that takes. A refusal (terms to accept, the limit reached) comes with the
 * API's message in the page's language. Reads cookies: call inside <Suspense>.
 */
export async function getQuote(locale: Locale, category: string, adType: AdType): Promise<{ status: "ok"; value: Quote } | { status: "refused"; message: string } | { status: "unavailable" }> {
  const api = await serverApi(locale);

  try {
    const { data, error } = await api.GET("/posting/quote", { params: { query: { category, ad_type: adType } }, signal: AbortSignal.timeout(5000) });
    if (data) return { status: "ok", value: data.data };
    return isApiError(error) ? { status: "refused", message: error.error.message } : { status: "unavailable" };
  } catch {
    return { status: "unavailable" };
  }
}

/** One of the member's own ads, for its status page (GET /api/v1/me/listings/{id}). Reads cookies: call inside <Suspense>. */
export async function getMyListing(locale: Locale, id: string): Promise<MemberAnswer<MyListing>> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/listings/{id}", { params: { path: { id } }, signal: AbortSignal.timeout(5000) });
    return data ? { status: "ok", value: data.data } : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}

/** Whether the last decision on one of the member's ads can be appealed, or where its appeal is (K-2-19). */
export type MyAppeal = components["schemas"]["AppealResource"];

/**
 * The appeal of one of the member's ads (GET /api/v1/me/listings/{id}/appeal). Reads cookies:
 * call inside <Suspense>. Null when the API cannot answer: the status page still shows the ad.
 */
export async function getMyAppeal(locale: Locale, id: string): Promise<MyAppeal | null> {
  const api = await serverApi(locale);

  try {
    const { data } = await api.GET("/me/listings/{id}/appeal", { params: { path: { id } }, signal: AbortSignal.timeout(5000) });
    return data ? data.data : null;
  } catch {
    return null;
  }
}

/** A page of the member's own ads (GET /api/v1/me/listings), with the page numbers. */
export type MyListingsPage = { ads: MyListing[]; page: number; lastPage: number };

/** The member's ads, of one status or all, newest change first. Reads cookies: call inside <Suspense>. */
export async function getMyListings(locale: Locale, status: MyListing["status"] | null, page = 1): Promise<MemberAnswer<MyListingsPage>> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/listings", { params: { query: { ...(status ? { status } : {}), page } }, signal: AbortSignal.timeout(5000) });
    return data ? { status: "ok", value: { ads: data.data, page: data.meta.current_page, lastPage: data.meta.last_page } } : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}

/** How many of the member's ads have each status (GET /api/v1/me/listings/counts). Reads cookies. */
export async function getMyListingCounts(locale: Locale): Promise<Record<string, number>> {
  const api = await serverApi(locale);

  try {
    const { data } = await api.GET("/me/listings/counts", { signal: AbortSignal.timeout(5000) });
    return data ? data.data : {};
  } catch {
    return {};
  }
}

function failure(status: number): { status: "guest" | "paused" | "missing" | "unavailable" } {
  if (status === 401) return { status: "guest" };
  if (status === 503) return { status: "paused" };
  if (status === 404) return { status: "missing" };
  return { status: "unavailable" };
}
