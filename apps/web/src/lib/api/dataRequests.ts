import type { Locale } from "./locale";
import type { components, operations } from "./schema";
import { serverApi } from "./server";

export type DataRequest = components["schemas"]["DataRequestResource"];
export type DataRequestTerms = operations["v1.identity.data.index"]["responses"][200]["content"]["application/json"]["meta"];

export type DataRequestsAnswer =
  | { status: "ok"; requests: DataRequest[]; terms: DataRequestTerms }
  | { status: "guest" }
  | { status: "unavailable" };

/**
 * What the "Your data" page shows (K-4-18; 12 §3): the member's latest copies of their data, and
 * how long a copy lasts and how long before a closed account is erased (GET /me/data-requests).
 * Reads cookies: call inside <Suspense>.
 */
export async function getDataRequests(locale: Locale): Promise<DataRequestsAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/data-requests", { signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    if (!data) return { status: "unavailable" };

    return { status: "ok", requests: data.data, terms: data.meta };
  } catch {
    return { status: "unavailable" };
  }
}
