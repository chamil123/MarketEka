import type { Locale } from "./locale";
import type { Consents } from "./me";
import type { operations } from "./schema";
import { serverApi } from "./server";

export type NotificationSettings = operations["v1.notifications.settings.show"]["responses"][200]["content"]["application/json"]["data"];
export type NoticeKindChoice = NotificationSettings["kinds"][number];
export type Marketing = Consents["marketing"];

export type NotificationSettingsAnswer =
  | { status: "ok"; settings: NotificationSettings; marketing: Marketing }
  | { status: "guest" }
  | { status: "unavailable" };

/**
 * What the notification settings page shows (K-4-14, NTF-06; 09 §5.7): email and push per kind
 * of notice and quiet hours (GET /me/notification-settings), and the separate marketing choices
 * from the consent ledger (GET /me/consents), asked for together. Reads cookies: call inside
 * <Suspense>.
 */
export async function getNotificationSettings(locale: Locale): Promise<NotificationSettingsAnswer> {
  const api = await serverApi(locale);
  const signal = AbortSignal.timeout(5000);

  try {
    const [settings, consents] = await Promise.all([api.GET("/me/notification-settings", { signal }), api.GET("/me/consents", { signal })]);
    if (settings.response.status === 401) return { status: "guest" };
    if (!settings.data || !consents.data) return { status: "unavailable" };

    return { status: "ok", settings: settings.data.data, marketing: consents.data.data.marketing };
  } catch {
    return { status: "unavailable" };
  }
}
