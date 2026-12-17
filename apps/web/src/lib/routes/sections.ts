/**
 * The first part of every address a page answers inside a language tree ("/en/<section>/…"): the
 * folders of src/app/[lang] (a test keeps the two the same). Any other address is answered by the
 * "page not found" page; the proxy gives it the 404 status before the page streams (K-3-17), so
 * search engines do not take it for a page.
 */
export const SECTIONS: ReadonlySet<string> = new Set([
  "about",
  "account",
  "ad",
  "ads",
  "compare",
  "design",
  "favourites",
  "help",
  "manifest.webmanifest",
  "messages",
  "notifications",
  "offline",
  "post",
  "pricing",
  "privacy",
  "recent",
  "rules",
  "safety",
  "search",
  "seller",
  "shop",
  "sign-in",
  "terms",
]);

/** Whether a page may answer this address ("/si/ads/kandy": yes; "/si/no-such-page": no). Expects a path with its language. */
export function hasSection(pathname: string): boolean {
  const section = pathname.split("/")[2];
  return section === undefined || section === "" || SECTIONS.has(decodeURIComponent(section));
}
