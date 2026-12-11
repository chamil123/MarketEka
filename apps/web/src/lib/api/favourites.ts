import type { Locale } from "./locale";
import type { paths } from "./schema";
import { serverApi } from "./server";

export type SavedAdsPage = paths["/me/favourites"]["get"]["responses"][200]["content"]["application/json"]["data"];
export type SavedAd = SavedAdsPage["ads"][number];

export type SavedAdsAnswer = { status: "ok"; page: SavedAdsPage } | { status: "guest" } | { status: "unavailable" };

/**
 * One page of the member's saved ads (GET /api/v1/me/favourites, K-4-11), the newest saved first,
 * each as it is now. Reads cookies: call inside <Suspense>.
 */
export async function getSavedAds(locale: Locale, page: number): Promise<SavedAdsAnswer> {
  const api = await serverApi(locale);
  try {
    const { data, response } = await api.GET("/me/favourites", { params: { query: { page } }, signal: AbortSignal.timeout(5000) });
    if (data) return { status: "ok", page: data.data };
    return response.status === 401 ? { status: "guest" } : { status: "unavailable" };
  } catch {
    return { status: "unavailable" };
  }
}
