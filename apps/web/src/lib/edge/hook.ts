import { createHmac, timingSafeEqual } from "node:crypto";

/**
 * The API's call when ads change (K-3-18, the API's `App\Shared\Web\WebsiteCache`): POST
 * /hooks/cache with `X-Marketeka-Timestamp` and `X-Marketeka-Signature: sha256=<hex>`, the
 * HMAC-SHA256 of "<timestamp>.<body>" with WEBSITE_HOOK_SECRET. A call older or newer than five
 * minutes is refused, so a recorded one cannot be replayed later.
 */
export const HOOK_MAX_AGE_SECONDS = 300;

/** `sellers`: the public ids of the ads' sellers, whose profiles list them (K-2-13). */
export type CacheHook = { event: "ads.changed"; ads: { id: string; slug: string }[]; sellers: string[] };

export function verifyHook(body: string, timestamp: string | null, signature: string | null, secret: string, nowSeconds: number): boolean {
  if (!timestamp || !signature || !/^\d+$/.test(timestamp) || !signature.startsWith("sha256=")) return false;
  if (Math.abs(nowSeconds - Number(timestamp)) > HOOK_MAX_AGE_SECONDS) return false;

  const expected = Buffer.from(createHmac("sha256", secret).update(`${timestamp}.${body}`).digest("hex"));
  const given = Buffer.from(signature.slice("sha256=".length));
  return given.length === expected.length && timingSafeEqual(given, expected);
}

/** The hook's body, if it is one this site understands: ads, each with an id and a slug, and maybe their sellers. */
export function parseHook(body: string): CacheHook | null {
  let value: unknown;
  try {
    value = JSON.parse(body);
  } catch {
    return null;
  }
  if (typeof value !== "object" || value === null) return null;
  const { event, ads, sellers = [] } = value as { event?: unknown; ads?: unknown; sellers?: unknown };
  if (event !== "ads.changed" || !Array.isArray(ads) || !Array.isArray(sellers)) return null;
  const ulid = (id: unknown): id is string => typeof id === "string" && /^[0-9A-HJKMNP-TV-Z]{26}$/.test(id);
  const valid = ads.every((ad) => typeof ad === "object" && ad !== null && ulid(ad.id) && typeof ad.slug === "string") && sellers.every(ulid);
  return valid ? { event, ads, sellers } : null;
}
