import { HREFLANG, LOCALES } from "@/i18n/config";
import { localePath } from "@/i18n/paths";
import { adSubPath } from "@/lib/ads/url";
import type { SitemapAd, SitemapPage, SitemapSeller } from "@/lib/api/sitemap";
import { COUNTRY } from "@/lib/search/address";
import { THIN_PAGE_ADS } from "@/lib/search/heading";

/**
 * XML sitemaps (K-3-16, 12 §3.4). An address is given without its language ("/ads/kandy/cars"):
 * it is listed once per language, each with links to the others (hreflang, as on the pages) and
 * x-default, the bare path the proxy sends to the visitor's language.
 */
export type SitemapUrl = { path: string; lastmod?: string | null; images?: string[] };

/**
 * The pages that exist whatever the ads: home, all ads, the help centre and the about page (K-4-21),
 * the rules, the price page (K-2-23), the safety centre and the legal texts. Help pages and safety topics are linked from
 * their centres.
 */
export const STATIC_PATHS = ["", "/ads", "/help", "/about", "/rules", "/pricing", "/safety", "/terms", "/privacy"];

export function escapeXml(text: string): string {
  return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&apos;");
}

/** A results page's path, as its own address is written (K-3-14): place, category, then brand and model. */
export function landingPath(page: Pick<SitemapPage, "place" | "category" | "item">): string | null {
  if (!page.category) return page.place ? `/ads/${encodeURIComponent(page.place)}` : null;
  return `/ads/${[page.place ?? COUNTRY, page.category, ...page.item].map(encodeURIComponent).join("/")}`;
}

/** The static pages, then every results page with enough ads to be indexed (the same rule as its metadata). */
export function pageUrls(pages: SitemapPage[]): SitemapUrl[] {
  const landing = pages
    .filter((page) => page.count >= THIN_PAGE_ADS)
    .map(landingPath)
    .filter((path): path is string => path !== null);

  return [...STATIC_PATHS, ...new Set(landing)].map((path) => ({ path }));
}

export function adUrls(ads: SitemapAd[]): SitemapUrl[] {
  return ads.map((ad) => ({ path: adSubPath(ad.slug, ad.id), lastmod: ad.lastmod, images: ad.image ? [ad.image] : [] }));
}

/** Sellers' profiles (K-2-13): the API lists only those its own rule lets search engines index. */
export function sellerUrls(sellers: SitemapSeller[]): SitemapUrl[] {
  return sellers.map((seller) => ({ path: `/seller/${encodeURIComponent(seller.id)}`, lastmod: seller.lastmod }));
}

export function urlsetXml(urls: SitemapUrl[], site: string): string {
  const entries = urls.flatMap((url) => {
    const links = [
      ...LOCALES.map((l) => `<xhtml:link rel="alternate" hreflang="${HREFLANG[l]}" href="${escapeXml(site + localePath(l, url.path))}"/>`),
      `<xhtml:link rel="alternate" hreflang="x-default" href="${escapeXml(site + (url.path || "/"))}"/>`,
    ].join("");
    const extra =
      (url.lastmod ? `<lastmod>${escapeXml(url.lastmod)}</lastmod>` : "") +
      (url.images ?? []).map((image) => `<image:image><image:loc>${escapeXml(image)}</image:loc></image:image>`).join("");

    return LOCALES.map((l) => `<url><loc>${escapeXml(site + localePath(l, url.path))}</loc>${links}${extra}</url>`);
  });

  return (
    '<?xml version="1.0" encoding="UTF-8"?>\n' +
    '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">\n' +
    entries.join("\n") +
    "\n</urlset>\n"
  );
}

export function indexXml(files: { loc: string; lastmod?: string | null }[]): string {
  return (
    '<?xml version="1.0" encoding="UTF-8"?>\n' +
    '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' +
    files.map((file) => `<sitemap><loc>${escapeXml(file.loc)}</loc>${file.lastmod ? `<lastmod>${escapeXml(file.lastmod)}</lastmod>` : ""}</sitemap>`).join("\n") +
    "\n</sitemapindex>\n"
  );
}

export function xmlResponse(xml: string): Response {
  return new Response(xml, { headers: { "Content-Type": "application/xml; charset=utf-8" } });
}

/** No answer from the API: tell crawlers to come back, never hand them an empty list. */
export function unavailable(): Response {
  return new Response("Sitemap unavailable, try again later.", { status: 503, headers: { "Retry-After": "600", "Content-Type": "text/plain; charset=utf-8" } });
}
