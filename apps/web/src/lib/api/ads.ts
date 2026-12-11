import { cacheLife, cacheTag } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { components } from "./schema";

export type Ad = components["schemas"]["AdResource"];

/** An ad for its public page: shown, gone for good (410), not on the site (404), or no answer. */
/** `at`: when the answer was fetched; "posted 3 days ago" counts from it, so the page can be kept. */
export type AdAnswer = { status: "ok"; ad: Ad; at: string } | { status: "gone" } | { status: "missing" } | { status: "unavailable" };

/** The cache tag of an ad's data in every language: the API's hook forgets it when the ad changes (K-3-18). */
export function adCacheTag(id: string): string {
  return `ad-${id}`;
}

/**
 * An ad as buyers see it (GET /api/v1/ads/{id}, K-2-12), in one language. The same for everyone,
 * so it is cached, for minutes; when the ad changes, the API's hook forgets it at once (K-3-18).
 * No answer is kept for seconds only, as for search: a slow moment of the API must not show
 * "no longer available" for minutes (found in K-3-19's measuring).
 */
export async function getAd(locale: Locale, id: string): Promise<AdAnswer> {
  "use cache";
  cacheTag(adCacheTag(id));

  let answer: AdAnswer = { status: "unavailable" };
  try {
    const { data, response } = await publicApi(locale).GET("/ads/{id}", { params: { path: { id } }, signal: AbortSignal.timeout(3000) });
    // The time is read inside the cache, with the answer: read while rendering, it would make
    // Next.js refuse to prerender the page ("unstable value new Date()", lab run of 9 Dec 2026).
    if (data) answer = { status: "ok", ad: data.data, at: new Date().toISOString() };
    else if (response.status === 410) answer = { status: "gone" };
    else if (response.status === 404) answer = { status: "missing" };
  } catch {
    answer = { status: "unavailable" };
  }
  if (answer.status === "unavailable") cacheLife("seconds");
  else cacheLife("minutes");

  return answer;
}
