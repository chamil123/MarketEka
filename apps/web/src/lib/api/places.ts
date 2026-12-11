import { cacheLife } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";

export type District = { slug: string; name: string };

/**
 * The 25 districts in one language, sorted by the API in that language (GET /api/v1/locations).
 * The same for everyone and rarely changed, so cached for a day. Empty if the API cannot answer:
 * forms then offer no districts rather than failing, and the empty answer is kept for minutes only.
 */
export async function getDistricts(locale: Locale): Promise<District[]> {
  "use cache";

  let districts: District[] = [];
  try {
    const { data } = await publicApi(locale).GET("/locations", { signal: AbortSignal.timeout(3000) });
    districts = data ? data.data.map((place) => ({ slug: place.slug, name: place.name })) : [];
  } catch {
    districts = [];
  }
  if (districts.length > 0) cacheLife("days");
  else cacheLife("minutes");

  return districts;
}
