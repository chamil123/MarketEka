import type { MetadataRoute } from "next";
import { LOCALES } from "@/i18n/config";

/** The member's own pages and the component gallery: nothing for a search engine (K-3-16). */
export const PRIVATE_SECTIONS = ["account", "messages", "notifications", "post", "sign-in", "design"];

/**
 * What search engines may crawl (K-3-16, 12 §3.4): everything but the member's own pages (account,
 * messages, notifications, posting, signing in), the component gallery, and results pages with a
 * query (words, filters, an order, a page): those are not indexed anyway (K-3-14), and the
 * sitemaps list the pages that are. The API and the back office are on the API's host, whose own
 * robots.txt closes them.
 */
export function robotsRules(site: string): MetadataRoute.Robots {
  return {
    rules: {
      userAgent: "*",
      allow: "/",
      disallow: [...LOCALES.flatMap((locale) => PRIVATE_SECTIONS.map((section) => `/${locale}/${section}`)), "/*/ads?", "/*/ads/*?"],
    },
    sitemap: `${site}/sitemap.xml`,
  };
}
