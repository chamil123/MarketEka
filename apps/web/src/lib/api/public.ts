import createClient from "openapi-fetch";
import type { Locale } from "./locale";
import { patience } from "./patience";
import type { paths } from "./schema";
import { apiUrl } from "./url";

/**
 * API client for public data that is the same for every visitor (the site notice, categories,
 * places). It sends no cookies and reads no request headers, so it can be used inside 'use cache'
 * and its answers shared between visitors.
 */
export function publicApi(locale: Locale) {
  const client = createClient<paths>({
    baseUrl: `${apiUrl()}/api/v1`,
    headers: { Accept: "application/json", "X-Locale": locale, ...websiteKey() },
  });
  // A slow development PC may ask for a longer wait (API_TIMEOUT_MS); otherwise this does nothing.
  client.use(patience);

  return client;
}

/**
 * The website's key for the API's limits (API_WEBSITE_KEY; LIMITS_WEBSITE_KEY on the API). These
 * reads serve every visitor from this server's one address, so the API lets them through its
 * per-address limits when they carry it. Read on the server only: it is not NEXT_PUBLIC, so a
 * browser bundle never has it.
 */
export function websiteKey(): { "X-Site-Key"?: string } {
  const key = typeof window === "undefined" ? process.env.API_WEBSITE_KEY : undefined;

  return key ? { "X-Site-Key": key } : {};
}
