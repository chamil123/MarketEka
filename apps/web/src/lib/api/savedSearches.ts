import type { Locale } from "./locale";
import type { components } from "./schema";
import { serverApi } from "./server";

export type SavedSearch = components["schemas"]["SavedSearchResource"];

export type SavedSearchesAnswer = { status: "ok"; searches: SavedSearch[] } | { status: "guest" } | { status: "unavailable" };

/**
 * The member's saved searches (GET /api/v1/me/searches, K-4-12), the newest first, described in
 * the page's language. Reads cookies: call inside <Suspense>.
 */
export async function getSavedSearches(locale: Locale): Promise<SavedSearchesAnswer> {
  const api = await serverApi(locale);
  try {
    const { data, response } = await api.GET("/me/searches", { signal: AbortSignal.timeout(5000) });
    if (data) return { status: "ok", searches: data.data };
    return response.status === 401 ? { status: "guest" } : { status: "unavailable" };
  } catch {
    return { status: "unavailable" };
  }
}
