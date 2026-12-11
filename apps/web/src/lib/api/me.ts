import type { Locale } from "./locale";
import type { Phone } from "./posting";
import type { components, operations } from "./schema";
import { serverApi } from "./server";

export type Member = components["schemas"]["UserResource"];
export type Device = components["schemas"]["DeviceResource"];
export type Consents = operations["v1.identity.consents.show"]["responses"][200]["content"]["application/json"]["data"];

export type MeResult = { status: "member"; user: Member } | { status: "guest" } | { status: "unavailable" };

export type AccountResult =
  | { status: "member"; user: Member; devices: Device[]; consents: Consents; phones: Phone[] }
  | { status: "guest" }
  | { status: "unavailable" };

/**
 * The signed-in member, from the visitor's session cookie (GET /api/v1/me). It reads cookies:
 * call it in a component inside <Suspense>, never at the top of a layout. "unavailable" means the
 * API could not answer; pages say so rather than treating the visitor as signed out.
 */
export async function getMe(locale: Locale): Promise<MeResult> {
  // Outside the try: during prerendering, reading cookies must be allowed to postpone the render.
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me", { signal: AbortSignal.timeout(5000) });
    if (data) return { status: "member", user: data.data };
    return response.status === 401 ? { status: "guest" } : { status: "unavailable" };
  } catch {
    return { status: "unavailable" };
  }
}

/**
 * Everything the account page shows (K-1-13, K-1-14): the member, their numbers, their signed-in
 * devices and their consents, asked for together. The same rules as getMe().
 */
export async function getAccount(locale: Locale): Promise<AccountResult> {
  const api = await serverApi(locale);
  const signal = AbortSignal.timeout(5000);

  try {
    const [me, devices, consents, phones] = await Promise.all([
      api.GET("/me", { signal }),
      api.GET("/me/sessions", { signal }),
      api.GET("/me/consents", { signal }),
      api.GET("/me/phones", { signal }),
    ]);
    if (me.response.status === 401) return { status: "guest" };
    if (!me.data || !devices.data || !consents.data || !phones.data) return { status: "unavailable" };

    return { status: "member", user: me.data.data, devices: devices.data.data, consents: consents.data.data, phones: phones.data.data };
  } catch {
    return { status: "unavailable" };
  }
}

/** The member's consents alone, for the page that asks them to accept new documents. */
export async function getConsents(locale: Locale): Promise<{ status: "member"; consents: Consents } | { status: "guest" } | { status: "unavailable" }> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/consents", { signal: AbortSignal.timeout(5000) });
    if (data) return { status: "member", consents: data.data };
    return response.status === 401 ? { status: "guest" } : { status: "unavailable" };
  } catch {
    return { status: "unavailable" };
  }
}
