import type { Locale } from "./locale";
import type { components } from "./schema";
import { serverApi } from "./server";

export type ViewedAd = components["schemas"]["ViewedAdResource"];

export type ViewedAnswer = { status: "ok"; ads: ViewedAd[] } | { status: "guest" } | { status: "unavailable" };

/**
 * The member's recently viewed ads (GET /api/v1/me/recently-viewed, K-4-15), the latest first.
 * A guest's are on their device: `guest` sends the page to read them there. Reads cookies: call
 * inside <Suspense>.
 */
export async function getRecentlyViewed(locale: Locale): Promise<ViewedAnswer> {
  const api = await serverApi(locale);
  try {
    const { data, response } = await api.GET("/me/recently-viewed", { signal: AbortSignal.timeout(5000) });
    if (data) return { status: "ok", ads: data.data };
    return response.status === 401 ? { status: "guest" } : { status: "unavailable" };
  } catch {
    return { status: "unavailable" };
  }
}
