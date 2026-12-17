import type { Locale } from "@/i18n/config";
import { serverApi } from "./server";
import type { operations } from "./schema";

/*
 * A business's analytics (K-5-08, GET /me/business/figures) and what a boost did
 * (GET /me/ads/{id}/boost-results). Reading reads the session's cookies: call inside <Suspense>.
 */

export type BusinessFigures = operations["v1.business.figures"]["responses"][200]["content"]["application/json"];
export type FigureCounts = BusinessFigures["data"]["totals"];
export type FigureAd = BusinessFigures["data"]["ads"][number];
export type BoostResult = operations["v1.billing.boosts.results"]["responses"][200]["content"]["application/json"]["data"][number];

/** The figures' address carries the period and, for the owner and managers, one member. */
export type FigureFilters = { days?: number; member?: string };

export type FiguresAnswer =
  | { status: "ok"; figures: BusinessFigures }
  | { status: "guest" }
  | { status: "none" }
  | { status: "notVerified" }
  | { status: "closed" }
  | { status: "unavailable" };

/** The filters from the page's address; anything else is left out. */
export function figureFilters(query: Record<string, string | string[] | undefined>): FigureFilters {
  const one = (value: string | string[] | undefined) => (Array.isArray(value) ? value[0] : value);
  const days = Number(one(query.days));
  const member = one(query.member);
  return {
    ...(Number.isInteger(days) && days > 0 && days <= 366 ? { days } : {}),
    ...(member && /^[0-9A-Za-z]{26}$/.test(member) ? { member } : {}),
  };
}

/**
 * How a figure compares with the days before: up or down by a whole percent, the same, or "new"
 * when there was none before (a percent of nothing means nothing).
 */
export function change(now: number, before: number): { kind: "up" | "down"; percent: number } | { kind: "same" | "fresh" } {
  if (now === before) return { kind: "same" };
  if (before === 0) return { kind: "fresh" };
  const percent = Math.round((Math.abs(now - before) / before) * 100);
  return { kind: now > before ? "up" : "down", percent };
}

export async function getBusinessFigures(locale: Locale, filters: FigureFilters): Promise<FiguresAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, error, response } = await api.GET("/me/business/figures", { params: { query: filters }, signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    const code = (error as { error?: { code?: string } } | undefined)?.error?.code;
    if (response.status === 503 && code === "feature_off") return { status: "closed" };
    if (response.status === 404 && code === "no_team") return { status: "none" };
    if (response.status === 409 && code === "business_not_verified") return { status: "notVerified" };
    // A period no longer offered: the default one.
    if (response.status === 422 && filters.days !== undefined) return getBusinessFigures(locale, { ...filters, days: undefined });
    if (!data) return { status: "unavailable" };

    return { status: "ok", figures: data };
  } catch {
    return { status: "unavailable" };
  }
}

/** What each boost of the member's ad did; empty when it has none, or when it cannot be read. */
export async function getBoostResults(locale: Locale, adId: string): Promise<BoostResult[]> {
  const api = await serverApi(locale);

  try {
    const { data } = await api.GET("/me/ads/{id}/boost-results", { params: { path: { id: adId } }, signal: AbortSignal.timeout(5000) });
    return data?.data ?? [];
  } catch {
    return [];
  }
}
