import { cacheLife, cacheTag } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { paths } from "./schema";
import { sellerCacheTag } from "./sellers";

export type Shop = paths["/shops/{id}"]["get"]["responses"][200]["content"]["application/json"]["data"];

/** A shop's page: shown, not there (404, or business accounts are off), or no answer. */
export type ShopAnswer = { status: "ok"; shop: Shop } | { status: "missing" } | { status: "unavailable" };

/**
 * A verified business's shop page (GET /api/v1/shops/{id}, K-5-03), in one language: its logo,
 * what it says about itself, its hours and branches. The same for everyone, so it is cached for
 * minutes, and forgotten with the seller's profile; no answer is kept for seconds only.
 */
export async function getShop(locale: Locale, id: string): Promise<ShopAnswer> {
  "use cache";
  cacheTag(sellerCacheTag(id));

  let answer: ShopAnswer = { status: "unavailable" };
  try {
    const { data, response } = await publicApi(locale).GET("/shops/{id}", { params: { path: { id } }, signal: AbortSignal.timeout(3000) });
    if (data) answer = { status: "ok", shop: data.data };
    // 503 feature_off: business accounts are closed, so no shop is open.
    else if (response.status === 404 || response.status === 422 || response.status === 503) answer = { status: "missing" };
  } catch {
    answer = { status: "unavailable" };
  }
  if (answer.status === "unavailable") cacheLife("seconds");
  else cacheLife("minutes");

  return answer;
}
