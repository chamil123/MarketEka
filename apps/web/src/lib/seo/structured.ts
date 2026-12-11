import { HREFLANG, type Locale } from "@/i18n/config";
import { localePath } from "@/i18n/paths";
import { adPath } from "@/lib/ads/url";
import type { SearchAdCard } from "@/lib/api/search";

/**
 * Structured data of the site and of results pages (K-3-15, 12 §3.2). Ad pages: lib/ads/structured.
 * Each says only what its page shows.
 */

/** The home page's WebSite, with the site search a search engine may offer, and the Organization. */
export function siteJsonLd(name: string, locale: Locale, site: string): Record<string, unknown>[] {
  return [
    {
      "@context": "https://schema.org",
      "@type": "WebSite",
      name,
      url: site + localePath(locale, ""),
      inLanguage: HREFLANG[locale],
      potentialAction: {
        "@type": "SearchAction",
        target: { "@type": "EntryPoint", urlTemplate: `${site}${localePath(locale, "/ads")}?q={search_term_string}` },
        "query-input": "required name=search_term_string",
      },
    },
    // The logo joins with the brand kit (K-0-15).
    { "@context": "https://schema.org", "@type": "Organization", name, url: `${site}/` },
  ];
}

/** A results page's ads, in the order shown: their place in the whole list, their address and title. */
export function itemListJsonLd(ads: Pick<SearchAdCard, "id" | "slug" | "title">[], locale: Locale, site: string, first: number): Record<string, unknown> {
  return {
    "@context": "https://schema.org",
    "@type": "ItemList",
    itemListElement: ads.map((ad, i) => ({ "@type": "ListItem", position: first + i, url: site + adPath(locale, ad.slug, ad.id), name: ad.title })),
  };
}
