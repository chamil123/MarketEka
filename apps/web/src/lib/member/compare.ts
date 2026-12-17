import type { Locale } from "@/i18n/config";
import { localePath } from "@/i18n/paths";

type Store = Pick<Storage, "getItem" | "setItem">;

/**
 * The ads a visitor chose to compare (K-5-15, BUY-02): kept on their device only, never sent to
 * Marketeka. At most 3 [A] (what fits side by side on a phone that scrolls sideways), and of one
 * category, because the rows of the comparison are that category's fields. An ad of another
 * category starts the list again. Storage can be missing or refuse: the pages work without it.
 */
export type CompareItem = { id: string; category: string };
export type CompareChange = "added" | "removed" | "full" | "restarted";

export const COMPARE_MAX = 3;
/** Heard by every compare button and link on the page when the list changes. */
export const COMPARE_EVENT = "marketeka:compare";

const KEY = "marketeka.compare";
const ULID = /^[0-9A-Za-z]{26}$/;

/** The ids in a comparison page's address (`?ids=a,b,c`): ULIDs only, each once, at most 3. */
export function compareIds(value: string | string[] | undefined): string[] {
  const text = Array.isArray(value) ? value.join(",") : (value ?? "");
  return [...new Set(text.split(",").filter((id) => ULID.test(id)))].slice(0, COMPARE_MAX);
}

/** The comparison page of these ads, in one language. */
export function comparePath(locale: Locale, ids: readonly string[]): string {
  const path = localePath(locale, "/compare");
  return ids.length === 0 ? path : `${path}?ids=${ids.join(",")}`;
}

/** The list on this device; anything unreadable is left out. */
export function compareList(storage: Pick<Storage, "getItem"> | undefined): CompareItem[] {
  if (!storage) return [];
  let value: unknown;
  try {
    value = JSON.parse(storage.getItem(KEY) ?? "[]");
  } catch {
    return [];
  }
  if (!Array.isArray(value)) return [];

  const list: CompareItem[] = [];
  for (const item of value) {
    if (!item || typeof item !== "object") continue;
    const { id, category } = item as Record<string, unknown>;
    if (typeof id !== "string" || !ULID.test(id) || typeof category !== "string" || category === "" || list.some((kept) => kept.id === id)) continue;
    // One category: the first ad's.
    if (list.length > 0 && list[0].category !== category) continue;
    list.push({ id, category });
  }
  return list.slice(0, COMPARE_MAX);
}

/**
 * The list after the visitor taps "Compare" on an ad: taken off when it was there; added when
 * there is room; a list of another category starts again with this ad; a full list stays as it is.
 */
export function toggleCompare(list: readonly CompareItem[], item: CompareItem): { list: CompareItem[]; change: CompareChange } {
  if (list.some((kept) => kept.id === item.id)) return { list: list.filter((kept) => kept.id !== item.id), change: "removed" };
  if (list.length > 0 && list[0].category !== item.category) return { list: [item], change: "restarted" };
  if (list.length >= COMPARE_MAX) return { list: [...list], change: "full" };
  return { list: [...list, item], change: "added" };
}

/** Keeps the list on this device. False when the device refused: the caller says nothing was kept. */
export function saveCompare(storage: Store | undefined, list: readonly CompareItem[]): boolean {
  if (!storage) return false;
  try {
    storage.setItem(KEY, JSON.stringify(list));
    return true;
  } catch {
    return false;
  }
}
