import type { Locale } from "./locale";
import type { components } from "./schema";
import { serverApi } from "./server";

export type ReportReason = components["schemas"]["ReportReasonResource"];
export type Report = components["schemas"]["ReportResource"];
export type ReportTarget = components["schemas"]["ReportTarget"];

/**
 * The reasons a member chooses from when they report a conversation (K-4-07) or an ad (K-4-08)
 * (GET /api/v1/reports/reasons), worded for it, in the page's language and in the order to show
 * them. Null when the API cannot answer: the page then says so rather than show a form that cannot
 * be sent.
 */
export async function getReportReasons(locale: Locale, target: ReportTarget = "conversation"): Promise<ReportReason[] | null> {
  const api = await serverApi(locale);
  try {
    const { data } = await api.GET("/reports/reasons", { params: { query: { target } }, signal: AbortSignal.timeout(5000) });
    return data ? data.data : null;
  } catch {
    return null;
  }
}
