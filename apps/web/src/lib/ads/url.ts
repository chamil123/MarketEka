import type { Locale } from "@/i18n/config";
import { localePath } from "@/i18n/paths";

/** An ad's id: a ULID, 26 letters and digits. */
const ID = /^[0-9A-Za-z]{26}$/;

/** The ad page's sub-path, the same in every language (09 §3): /ad/{slug}-{id}. */
export function adSubPath(slug: string, id: string): string {
  return `/ad/${slug ? `${slug}-` : ""}${id}`;
}

/** The ad page in one language: /si/ad/toyota-axio-2017-01J…. */
export function adPath(locale: Locale, slug: string, id: string): string {
  return localePath(locale, adSubPath(slug, id));
}

/**
 * Reads the last part of an ad's address: the id is its last 26 characters, the rest the slug.
 * Null when it holds no id. The slug is only for people; the page is found by the id, and an
 * address with an old or wrong slug is sent to the right one.
 */
export function parseAdSegment(segment: string): { slug: string; id: string } | null {
  const decoded = decodeURIComponent(segment);
  const id = decoded.slice(-26);
  if (!ID.test(id)) return null;
  const rest = decoded.slice(0, -26);
  if (rest !== "" && !rest.endsWith("-")) return null;

  return { slug: rest.replace(/-$/, ""), id };
}
