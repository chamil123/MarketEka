import type { MetadataRoute } from "next";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";

/** The brand's colours, as the theme colour of the shell (layout.tsx's viewport) has them. */
export const THEME_COLOR = "#111032";
export const BACKGROUND_COLOR = "#ffffff";

/**
 * The web app manifest in one language (K-4-23, PLT-01): installing the site from a page in Sinhala
 * gives an app named and opening in Sinhala. One app whatever the language (`id`), so installing
 * it again in another language replaces it. Opens as its own window, without the browser's bar.
 * Shortcuts (a long press on the icon): post an ad, messages, search.
 */
export function webManifest(locale: Locale, t: Dictionary): MetadataRoute.Manifest {
  return {
    id: "/",
    name: t.brand,
    short_name: t.brand,
    description: t.tagline,
    lang: locale,
    dir: "ltr",
    start_url: localePath(locale, ""),
    scope: "/",
    display: "standalone",
    orientation: "portrait",
    background_color: BACKGROUND_COLOR,
    theme_color: THEME_COLOR,
    categories: ["shopping", "business"],
    icons: [
      { src: "/icons/icon-192.png", sizes: "192x192", type: "image/png", purpose: "any" },
      { src: "/icons/icon-512.png", sizes: "512x512", type: "image/png", purpose: "any" },
      { src: "/icons/icon-maskable-512.png", sizes: "512x512", type: "image/png", purpose: "maskable" },
      { src: "/icons/icon.svg", sizes: "any", type: "image/svg+xml", purpose: "any" },
    ],
    shortcuts: [
      { name: t.nav.post, short_name: t.nav.postShort, url: localePath(locale, "/post"), icons: [{ src: "/icons/icon-192.png", sizes: "192x192" }] },
      { name: t.nav.messages, url: localePath(locale, "/messages"), icons: [{ src: "/icons/icon-192.png", sizes: "192x192" }] },
      { name: t.nav.search, url: localePath(locale, "/ads"), icons: [{ src: "/icons/icon-192.png", sizes: "192x192" }] },
    ],
  };
}
