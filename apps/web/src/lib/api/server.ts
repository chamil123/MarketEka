import createClient from "openapi-fetch";
import { cookies, headers } from "next/headers";
import type { Locale } from "./locale";
import { patience } from "./patience";
import type { paths } from "./schema";
import { apiUrl } from "./url";

/**
 * API client for one visitor, in Server Components, Route Handlers and Server Actions.
 *
 * Forwards the visitor's cookies (so the API sees their Sanctum session), the page's language
 * (X-Locale) and the request id a proxy gave the visit (X-Request-Id), so one id follows a page
 * render into the API logs.
 * Server-side calls go straight to the API (API_URL), not through the browser, so no CORS applies.
 *
 * It reads cookies and headers, so a component that uses it must sit inside <Suspense>, and its
 * answers are never cached. For data that is the same for everyone, use publicApi().
 */
export async function serverApi(locale: Locale) {
  const [cookieStore, incoming] = await Promise.all([cookies(), headers()]);
  const forwardedFor = incoming.get("x-forwarded-for");
  // The id of the visitor's request, when a proxy set one; otherwise the API makes its own.
  const requestId = incoming.get("x-request-id");

  const client = createClient<paths>({
    baseUrl: `${apiUrl()}/api/v1`,
    headers: {
      Accept: "application/json",
      "X-Locale": locale,
      cookie: cookieStore.toString(),
      // Sanctum treats a request as a website session only when it comes from a stateful domain.
      Referer: process.env.SITE_URL ?? "http://localhost:3000",
      // The visitor's address, for the API's per-address limits. The API believes it only from
      // proxies it trusts (TrustProxies); until then, all website calls share the server's address.
      ...(forwardedFor ? { "X-Forwarded-For": forwardedFor } : {}),
      ...(requestId ? { "X-Request-Id": requestId } : {}),
    },
  });
  // A slow development PC may ask for a longer wait (API_TIMEOUT_MS); otherwise this does nothing.
  client.use(patience);

  return client;
}
