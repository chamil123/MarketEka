import type { Middleware } from "openapi-fetch";

/**
 * How long the website's server waits for the API when API_TIMEOUT_MS says so, in milliseconds;
 * null when it is not set (the normal case).
 *
 * Every call has its own short limit (3 to 5 seconds). That is right for production: the API
 * answers in a fraction of a second, and a page should say "try again in a moment" rather than
 * hang. A development PC can be far slower: `php artisan serve` answers one request at a time on
 * Windows, a page asks for several things at once, and they wait in a line. The short limits then
 * show "not working" although the API would have answered. API_TIMEOUT_MS replaces them all with
 * one longer wait. Leave it empty in production.
 */
export function apiPatience(): number | null {
  const ms = Number(process.env.API_TIMEOUT_MS);

  return Number.isFinite(ms) && ms > 0 ? ms : null;
}

/**
 * For publicApi() and serverApi(): a call waits API_TIMEOUT_MS instead of its own limit. It does
 * nothing when the setting is empty.
 */
export const patience: Middleware = {
  onRequest({ request }) {
    const ms = apiPatience();

    // A request made from another takes the new signal in place of the old one.
    return ms === null ? undefined : new Request(request, { signal: AbortSignal.timeout(ms) });
  },
};
