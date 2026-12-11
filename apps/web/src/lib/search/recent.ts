import type { Locale } from "@/i18n/config";

/**
 * The buyer's last search, kept on their device only (K-3-11, 09 §5.1 "continue where you left
 * off"): never sent to Marketeka. One per language, because its words are that language's.
 * Storage can be missing or refuse (private windows, full storage): every read and write is
 * allowed to fail, and the page works without it.
 */
export type RecentSearch = { path: string; label: string };

const PREFIX = "marketeka.lastSearch.";
const LABEL_MAX = 120;

function key(locale: Locale): string {
  return `${PREFIX}${locale}`;
}

/** The sub-path of a results page's address, without its language: "/si/ads/kandy/cars?q=axio" -> "/ads/kandy/cars?q=axio". */
export function subPath(href: string): string {
  return href.replace(/^\/[^/?#]+/, "") || "/";
}

export function rememberSearch(storage: Pick<Storage, "setItem"> | undefined, locale: Locale, search: RecentSearch): void {
  if (!storage || !search.path.startsWith("/ads")) return;
  try {
    storage.setItem(key(locale), JSON.stringify({ path: search.path, label: search.label.slice(0, LABEL_MAX) }));
  } catch {
    // Storage full or refused: nothing to remember.
  }
}

export function lastSearch(storage: Pick<Storage, "getItem"> | undefined, locale: Locale): RecentSearch | null {
  if (!storage) return null;
  try {
    const value: unknown = JSON.parse(storage.getItem(key(locale)) ?? "null");
    if (value && typeof value === "object" && "path" in value && "label" in value) {
      const { path, label } = value as Record<string, unknown>;
      // Only an address inside the results pages: what is stored is never trusted as a link elsewhere.
      if (typeof path === "string" && typeof label === "string" && /^\/ads(\/|\?|$)/.test(path) && !path.includes("//")) {
        return { path, label: label.slice(0, LABEL_MAX) };
      }
    }
  } catch {
    // Unreadable: as if nothing was kept.
  }
  return null;
}
