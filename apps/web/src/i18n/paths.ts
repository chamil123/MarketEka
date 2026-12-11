import { isLocale, type Locale } from "./config";

/** The language at the start of a path ("/si/ads" -> "si"), if any. */
export function localeOf(pathname: string): Locale | null {
  const first = pathname.split("/")[1] ?? "";
  return isLocale(first) ? first : null;
}

/**
 * The same page in another language: sub-paths are identical across languages (09 §3), so only
 * the first segment changes. "/si/ads/colombo?x=1" -> "/ta/ads/colombo?x=1".
 */
export function switchLocalePath(path: string, locale: Locale): string {
  const [pathname, query = ""] = path.split(/(?=[?#])/);
  const rest = localeOf(pathname) ? pathname.replace(/^\/[^/]+/, "") : pathname;
  const tail = rest === "/" ? "" : rest;
  return `/${locale}${tail}${query}`;
}

/** A path inside a language tree: localePath("si", "/ads") -> "/si/ads". */
export function localePath(locale: Locale, path = ""): string {
  const clean = path === "" || path === "/" ? "" : path.startsWith("/") ? path : `/${path}`;
  return `/${locale}${clean}`;
}
