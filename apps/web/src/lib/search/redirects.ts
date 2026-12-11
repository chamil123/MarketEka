import { COUNTRY, isSlug } from "./address";

/**
 * The one address of a results page (K-3-14, 12 §3.3), for the proxy's permanent redirects:
 *
 *   /en/ads/sri-lanka               -> /en/ads                 (all of Sri Lanka is no place)
 *   /en/ads?category=cars&fuel=x    -> /en/ads/sri-lanka/cars?fuel=x
 *   /en/ads/kandy?category=cars     -> /en/ads/kandy/cars
 *
 * Null when the address is already the one. Brand and model in the query are left to the page's
 * canonical link: only the API knows which fields they are.
 */
export function canonicalSearchRedirect(pathname: string, search: string): string | null {
  const match = /^\/([a-z]{2})\/ads(?:\/([a-z0-9][a-z0-9-]*))?\/?$/.exec(pathname);
  if (!match) return null;
  const [, lang, place] = match;
  const query = new URLSearchParams(search);
  const categories = query.getAll("category");

  if (categories.length === 1 && isSlug(categories[0])) {
    query.delete("category");
    const rest = query.toString().replaceAll("%2C", ",");
    return `/${lang}/ads/${place ?? COUNTRY}/${categories[0]}${rest ? `?${rest}` : ""}`;
  }
  if (place === COUNTRY) {
    const rest = query.toString().replaceAll("%2C", ",");
    return `/${lang}/ads${rest ? `?${rest}` : ""}`;
  }
  return null;
}
