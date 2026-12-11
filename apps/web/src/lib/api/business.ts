import type { Locale } from "./locale";
import type { components, operations } from "./schema";
import { serverApi } from "./server";

export type BusinessAccount = components["schemas"]["BusinessAccountResource"];
export type BusinessPlan = operations["v1.billing.my_plan"]["responses"][200]["content"]["application/json"]["data"];

export type BusinessAccountAnswer = { status: "ok"; account: BusinessAccount } | { status: "guest" } | { status: "closed" } | { status: "unavailable" };

/**
 * The member's business account (K-5-01): their business, where its verification stands, and what
 * the form offers (GET /me/business). "closed" while the `business_accounts` switch is off.
 * Reads cookies: call inside <Suspense>.
 */
export async function getBusinessAccount(locale: Locale): Promise<BusinessAccountAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, error, response } = await api.GET("/me/business", { signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    if (response.status === 503 && (error as { error?: { code?: string } } | undefined)?.error?.code === "feature_off") return { status: "closed" };
    if (!data) return { status: "unavailable" };

    return { status: "ok", account: data.data };
  } catch {
    return { status: "unavailable" };
  }
}

/**
 * The plan of the member's verified business (GET /me/plan, K-6-09): which, until when, how it
 * came. Null when the member has no verified business, or the API did not answer. Reads cookies:
 * call inside <Suspense>.
 */
export async function getBusinessPlan(locale: Locale): Promise<BusinessPlan | null> {
  const api = await serverApi(locale);

  try {
    const { data } = await api.GET("/me/plan", { signal: AbortSignal.timeout(5000) });
    return data ? data.data : null;
  } catch {
    return null;
  }
}
