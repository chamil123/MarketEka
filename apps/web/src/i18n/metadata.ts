import type { Metadata } from "next";
import { HREFLANG, LOCALES, type Locale } from "./config";
import { localePath } from "./paths";

/**
 * Canonical and hreflang links for a page that exists in all three languages (12 §3): each
 * language version is canonical to itself; x-default is the bare path, which the proxy sends to
 * the visitor's language.
 */
export function alternatesFor(locale: Locale, path = ""): Metadata["alternates"] {
  const languages: Record<string, string> = Object.fromEntries(
    LOCALES.map((l) => [HREFLANG[l], localePath(l, path)]),
  );
  languages["x-default"] = path === "" ? "/" : path;

  return { canonical: localePath(locale, path), languages };
}
