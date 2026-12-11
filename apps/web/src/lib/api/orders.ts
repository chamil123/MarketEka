import type { Locale } from "./locale";
import type { MemberAnswer } from "./posting";
import type { operations } from "./schema";
import { serverApi } from "./server";

type Data<Op extends keyof operations, Status extends number> = operations[Op]["responses"] extends Record<Status, { content: { "application/json": { data: infer D } } }> ? D : never;

/** The boosts a member can buy for one of their ads (GET /me/ads/{id}/boosts, K-6-07). */
export type BoostOffer = Data<"v1.billing.boosts.offer", 200>;
export type BoostChoice = BoostOffer["boosts"][number];
/** What a promo code takes off (POST /me/ads/{id}/boosts/quote, K-6-10). */
export type PromoQuote = Data<"v1.billing.boosts.quote", 200>;
/** The plans the owner of a verified business can buy (GET /me/plan/offer, K-6-09). */
export type PlanOffer = Data<"v1.billing.plan.offer", 200>;
/** One of the member's orders (GET /me/orders/{id}). */
export type MemberOrder = Data<"v1.billing.orders.show", 200>;
/** The gateway's page: post `fields` to `url` (null when nothing is left to pay). */
export type GatewayCheckout = NonNullable<Data<"v1.billing.orders.pay", 200>>;

/** An invoice ("INV-2026-000001") or credit note ("CN-2026-000001") of the member's (K-6-05). */
export type MemberInvoice = Data<"v1.billing.invoices.show", 200>;

export type OrdersPage = { orders: MemberOrder[]; page: number; lastPage: number; total: number };

/**
 * The boosts on offer for one of the member's ads, with their prices, the member's free boosts and
 * when each would start. "paused": buying is switched off (`member_checkout`). Reads cookies: call
 * inside <Suspense>.
 */
export async function getBoostOffer(locale: Locale, adId: string): Promise<MemberAnswer<BoostOffer>> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/ads/{id}/boosts", { params: { path: { id: adId } }, signal: AbortSignal.timeout(5000) });
    return data ? { status: "ok", value: data.data } : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}

/**
 * The plans on offer for the member's verified business, with their prices and when a new one
 * would start. "missing": no verified business; "paused": buying is switched off. Reads cookies:
 * call inside <Suspense>.
 */
export async function getPlanOffer(locale: Locale): Promise<MemberAnswer<PlanOffer>> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/plan/offer", { signal: AbortSignal.timeout(5000) });
    return data ? { status: "ok", value: data.data } : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}

/** One of the member's orders. Reads cookies: call inside <Suspense>. */
export async function getMyOrder(locale: Locale, id: string): Promise<MemberAnswer<MemberOrder>> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/orders/{id}", { params: { path: { id } }, signal: AbortSignal.timeout(5000) });
    return data ? { status: "ok", value: data.data } : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}

/** The member's orders, the newest first, 20 a page. Reads cookies: call inside <Suspense>. */
export async function getMyOrders(locale: Locale, page = 1): Promise<MemberAnswer<OrdersPage>> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/orders", { params: { query: { page } }, signal: AbortSignal.timeout(5000) });
    if (!data) return failure(response.status);

    return { status: "ok", value: { orders: data.data, page: data.meta.page, lastPage: data.meta.last_page, total: data.meta.total } };
  } catch {
    return { status: "unavailable" };
  }
}

/** An invoice or credit note of the member's, by its number. Reads cookies: call inside <Suspense>. */
export async function getMyInvoice(locale: Locale, number: string): Promise<MemberAnswer<MemberInvoice>> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/invoices/{number}", { params: { path: { number } }, signal: AbortSignal.timeout(5000) });
    return data ? { status: "ok", value: data.data } : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}

function failure(status: number): { status: "guest" | "paused" | "missing" | "unavailable" } {
  if (status === 401) return { status: "guest" };
  if (status === 503) return { status: "paused" };
  if (status === 404) return { status: "missing" };
  return { status: "unavailable" };
}
