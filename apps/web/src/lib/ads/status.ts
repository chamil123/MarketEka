/**
 * The HTTP status of an ad's page (K-3-17, 12 §3.6), for the proxy to set before the page streams
 * (a streamed page has already sent 200 when it learns the ad is gone):
 *
 *   200  live, or sold or ended in the last 30 days ("no longer available")
 *   410  gone for good: sold or ended longer ago, or removed for breaking the rules
 *   404  never on the site, or not now (in review, paused, held)
 *
 * From the API's `GET /ads/{id}/state`, remembered for a minute (as long as the page's own cache).
 * When the API does not answer in time, null: the page is drawn as usual and says it in words.
 */
const REMEMBER_MS = 60_000;
const REMEMBER_MAX = 5_000;
const TIMEOUT_MS = 1_500;

// Kept on globalThis: the proxy and the cache hook (K-3-18) are bundled apart, and the hook must
// clear what the proxy remembered in the same server process.
const SHARED = Symbol.for("marketeka.adStatuses");
const store = globalThis as unknown as Record<symbol, Map<string, { status: number; until: number }> | undefined>;
const remembered = (store[SHARED] ??= new Map<string, { status: number; until: number }>());

export type StatusOptions = { apiUrl: string; fetcher?: typeof fetch; now?: () => number };

export async function adPageStatus(id: string, { apiUrl, fetcher = fetch, now = Date.now }: StatusOptions): Promise<number | null> {
  const known = remembered.get(id);
  if (known && known.until > now()) return known.status;

  let status: number | null = null;
  try {
    const response = await fetcher(`${apiUrl.replace(/\/$/, "")}/api/v1/ads/${encodeURIComponent(id)}/state`, {
      headers: { Accept: "application/json" },
      signal: AbortSignal.timeout(TIMEOUT_MS),
    });
    status = [200, 404, 410].includes(response.status) ? response.status : null;
  } catch {
    status = null;
  }

  if (status !== null) {
    // Oldest first out, so the memory stays small.
    if (remembered.size >= REMEMBER_MAX) remembered.delete(remembered.keys().next().value as string);
    remembered.set(id, { status, until: now() + REMEMBER_MS });
  }
  return status;
}

/** An ad changed (K-3-18): its status is asked again on the next request. */
export function forgetAdStatus(id: string): void {
  remembered.delete(id);
}

/** For tests: forget what was remembered. */
export function forgetAdStatuses(): void {
  remembered.clear();
}
