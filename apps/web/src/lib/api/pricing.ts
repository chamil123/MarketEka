import { cacheLife } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { operations } from "./schema";

export type Pricing = operations["v1.catalogue.pricing"]["responses"][200]["content"]["application/json"]["data"];
export type Prices = operations["v1.billing.prices"]["responses"][200]["content"]["application/json"]["data"];

/**
 * What things cost (GET /api/v1/pricing, K-2-23): free at launch, how long ads run, and how long
 * before a price applies it is published. The same for everyone, cached for hours; null (the API
 * did not answer) is kept for minutes only.
 */
export async function getPricing(locale: Locale): Promise<Pricing | null> {
  "use cache";

  let pricing: Pricing | null = null;
  try {
    const { data } = await publicApi(locale).GET("/pricing", { signal: AbortSignal.timeout(3000) });
    pricing = data ? data.data : null;
  } catch {
    pricing = null;
  }
  if (pricing) cacheLife("hours");
  else cacheLife("minutes");

  return pricing;
}

/**
 * The published prices of boosts and plans (GET /api/v1/prices, K-6-01, BR9): each with its price
 * in force and those to come, from the day each starts. Cached for hours; null (the API did not
 * answer) for minutes only.
 */
export async function getPrices(locale: Locale): Promise<Prices | null> {
  "use cache";

  let prices: Prices | null = null;
  try {
    const { data } = await publicApi(locale).GET("/prices", { signal: AbortSignal.timeout(3000) });
    prices = data ? data.data : null;
  } catch {
    prices = null;
  }
  if (prices) cacheLife("hours");
  else cacheLife("minutes");

  return prices;
}
