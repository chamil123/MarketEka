import type { Locale } from "./locale";
import type { components } from "./schema";
import { serverApi } from "./server";

export type Notice = components["schemas"]["NotificationResource"];
export type NoticeGroup = Notice["group"];

export type NoticesAnswer =
  | { status: "ok"; notices: Notice[]; page: number; lastPage: number }
  | { status: "guest" }
  | { status: "unavailable" };

/**
 * The member's notification centre (GET /api/v1/me/notifications, K-2-22): the newest first, 20 a
 * page, of one group when given. Reads cookies: call inside <Suspense>.
 */
export async function getNotices(locale: Locale, group: NoticeGroup | null, page = 1): Promise<NoticesAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/notifications", {
      params: { query: { ...(group ? { group } : {}), page } },
      signal: AbortSignal.timeout(5000),
    });
    if (data) return { status: "ok", notices: data.data, page: data.meta.current_page, lastPage: data.meta.last_page };
    return response.status === 401 ? { status: "guest" } : { status: "unavailable" };
  } catch {
    return { status: "unavailable" };
  }
}
