import { cacheLife, cacheTag } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { paths } from "./schema";

export type SellerProfile = paths["/sellers/{id}"]["get"]["responses"][200]["content"]["application/json"]["data"];

/** A seller's profile: shown, not there (404), or no answer. */
export type SellerAnswer = { status: "ok"; seller: SellerProfile } | { status: "missing" } | { status: "unavailable" };

/**
 * A seller's public profile and one page of their live ads (GET /api/v1/sellers/{id}, K-2-13), in
 * one language. The same for everyone, so it is cached for minutes; no answer for seconds only.
 */
export async function getSeller(locale: Locale, id: string, page: number): Promise<SellerAnswer> {
  "use cache";
  // Forgotten when one of the seller's ads changes (the API's cache hook).
  cacheTag(sellerCacheTag(id));

  let answer: SellerAnswer = { status: "unavailable" };
  try {
    const { data, response } = await publicApi(locale).GET("/sellers/{id}", { params: { path: { id }, query: { page } }, signal: AbortSignal.timeout(3000) });
    if (data) answer = { status: "ok", seller: data.data };
    else if (response.status === 404 || response.status === 422) answer = { status: "missing" };
  } catch {
    answer = { status: "unavailable" };
  }
  if (answer.status === "unavailable") cacheLife("seconds");
  else cacheLife("minutes");

  return answer;
}

export function sellerCacheTag(id: string): string {
  return `seller-${id}`;
}

/** The page asked for in the address: 1 unless it is a whole number from 2 up. */
export function pageOf(value: string | string[] | undefined): number {
  return typeof value === "string" && /^[1-9][0-9]{0,3}$/.test(value) ? Number(value) : 1;
}
