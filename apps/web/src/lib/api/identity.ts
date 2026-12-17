import type { Locale } from "./locale";
import type { components } from "./schema";
import { serverApi } from "./server";

export type IdentityCheck = components["schemas"]["IdentityCheckResource"];

export type IdentityCheckAnswer = { status: "ok"; check: IdentityCheck } | { status: "guest" } | { status: "closed" } | { status: "unavailable" };

/**
 * The member's optional identity check (K-5-10): where it stands and what the form offers
 * (GET /me/identity-check). "closed" while the `identity_verification` switch is off.
 * Reads cookies: call inside <Suspense>.
 */
export async function getIdentityCheck(locale: Locale): Promise<IdentityCheckAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, error, response } = await api.GET("/me/identity-check", { signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    if (response.status === 503 && (error as { error?: { code?: string } } | undefined)?.error?.code === "feature_off") return { status: "closed" };
    if (!data) return { status: "unavailable" };

    return { status: "ok", check: data.data };
  } catch {
    return { status: "unavailable" };
  }
}
