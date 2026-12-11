import { useSyncExternalStore } from "react";
import type { browserApi } from "@/lib/api/browser";

/**
 * The navigation's counts (K-4-01): unread notifications for the bell, unread messages for
 * Messages. Asked for once, in the browser (GET /api/v1/me/unread), and shared by the bell and
 * both navigation bars, so a page costs one request. Null until known, and for a guest.
 */
export type Badges = { notifications: number; messages: number } | null;

let current: Badges = null;
const listeners = new Set<() => void>();

/** The counts as last known. */
export function badgesNow(): Badges {
  return current;
}

export function setBadges(value: Badges): void {
  current = value;
  listeners.forEach((listener) => listener());
}

/** Asks the API for the counts again: on each page, and when the chat or the centre changed them. */
export async function refreshBadges(api: ReturnType<typeof browserApi>): Promise<void> {
  try {
    const { data } = await api.GET("/me/unread");
    setBadges(data ? data.data : null);
  } catch {
    // No connection: keep what is shown.
  }
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

/** The counts, in a client component. Null on the server and until the first answer. */
export function useBadges(): Badges {
  return useSyncExternalStore(subscribe, badgesNow, () => null);
}

/** "9+" past nine, as the badges show it. */
export function badgeText(count: number): string {
  return count > 9 ? "9+" : String(count);
}
