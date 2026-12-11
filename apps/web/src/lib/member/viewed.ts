import type { browserApi } from "@/lib/api/browser";
import { loadSaved, savedNow } from "./favourites";

type Api = ReturnType<typeof browserApi>;
type Store = Pick<Storage, "getItem" | "setItem" | "removeItem">;

/**
 * Recently viewed ads (K-4-15, SRC-10; 05 §B "local storage for guests, server for members").
 * A member's are kept by the API (PUT /me/recently-viewed/{id}). A guest's are kept on their
 * device only, never sent to Marketeka until they sign in: then they join the member's list
 * (POST /me/recently-viewed) and the device forgets them. The same bounds as the API's
 * (`search.recently_viewed`): at most 50, each for 90 days. Storage can be missing or refuse:
 * every read and write may fail, and the pages work without it.
 */
export type DeviceView = { id: string; at: string };

export const VIEWED_MAX = 50;
export const VIEWED_DAYS = 90;

const KEY = "marketeka.viewed";
const ULID = /^[0-9A-Za-z]{26}$/;
const DAY = 24 * 3600 * 1000;

/** The browser's storage, or nothing when it refuses (private windows, blocked storage). */
export function deviceStorage(): Store | undefined {
  try {
    return window.localStorage;
  } catch {
    return undefined;
  }
}

/** The ads viewed on this device, the latest first; anything unreadable or too old is left out. */
export function deviceViews(storage: Pick<Storage, "getItem"> | undefined, now: Date = new Date()): DeviceView[] {
  if (!storage) return [];
  let value: unknown;
  try {
    value = JSON.parse(storage.getItem(KEY) ?? "[]");
  } catch {
    return [];
  }
  if (!Array.isArray(value)) return [];

  const oldest = now.getTime() - VIEWED_DAYS * DAY;
  const seen = new Set<string>();
  const views: DeviceView[] = [];
  for (const item of value) {
    if (!item || typeof item !== "object") continue;
    const { id, at } = item as Record<string, unknown>;
    if (typeof id !== "string" || !ULID.test(id) || typeof at !== "string" || seen.has(id)) continue;
    const time = Date.parse(at);
    if (Number.isNaN(time) || time < oldest) continue;
    seen.add(id);
    views.push({ id, at: new Date(Math.min(time, now.getTime())).toISOString() });
  }
  views.sort((a, b) => b.at.localeCompare(a.at));
  return views.slice(0, VIEWED_MAX);
}

/** Puts an ad at the top of this device's list. */
export function rememberView(storage: Store | undefined, id: string, now: Date = new Date()): void {
  if (!storage || !ULID.test(id)) return;
  const views = [{ id, at: now.toISOString() }, ...deviceViews(storage, now).filter((view) => view.id !== id)].slice(0, VIEWED_MAX);
  try {
    storage.setItem(KEY, JSON.stringify(views));
  } catch {
    // Storage full or refused: nothing kept.
  }
}

/** Takes one ad off this device's list. */
export function forgetDeviceView(storage: Store | undefined, id: string, now: Date = new Date()): void {
  if (!storage) return;
  try {
    storage.setItem(KEY, JSON.stringify(deviceViews(storage, now).filter((view) => view.id !== id)));
  } catch {
    // Storage full or refused: nothing changed.
  }
}

/** Empties this device's list. */
export function forgetDeviceViews(storage: Store | undefined): void {
  try {
    storage?.removeItem(KEY);
  } catch {
    // Refused: nothing to do.
  }
}

/**
 * Gives a signed-in member's account the ads viewed on this device as a guest, then the device
 * forgets them. True when there was something to give and the API took it.
 */
export async function mergeDeviceViews(api: Api, storage: Store | undefined): Promise<boolean> {
  const views = deviceViews(storage);
  if (views.length === 0) return false;
  try {
    const { response } = await api.POST("/me/recently-viewed", { body: { views: views.map((view) => ({ id: view.id, viewed_at: view.at })) } });
    if (!response.ok) return false;
    forgetDeviceViews(storage);
    return true;
  } catch {
    return false;
  }
}

/**
 * Records that the ad page in front of the reader was opened: in the member's account, or on
 * this device for a guest (and while it is not known which, in case the API cannot answer).
 * Who is reading is asked once a page, with the hearts (lib/member/favourites).
 */
export async function recordView(api: Api, storage: Store | undefined, id: string): Promise<void> {
  await loadSaved(api);
  const who = savedNow().status;

  if (who !== "member") {
    rememberView(storage, id);
    return;
  }
  try {
    await api.PUT("/me/recently-viewed/{id}", { params: { path: { id } } });
  } catch {
    // No connection: this view is not kept.
  }
  await mergeDeviceViews(api, storage);
}
