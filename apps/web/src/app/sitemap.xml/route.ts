import { siteUrl } from "@/lib/ads/structured";
import { getSitemapFiles } from "@/lib/api/sitemap";
import { indexXml, unavailable, xmlResponse } from "@/lib/seo/sitemap";

/**
 * The sitemap index (K-3-16, 12 §3.4): the pages' sitemap, the sellers' profiles, then one sitemap per file of live ads,
 * dated by the last change among its ads. Named in robots.txt.
 */
export async function GET(): Promise<Response> {
  const files = await getSitemapFiles();
  if (files === null) return unavailable();
  const site = siteUrl();

  return xmlResponse(
    indexXml([
      { loc: `${site}/sitemaps/pages.xml` },
      { loc: `${site}/sitemaps/sellers.xml` },
      ...files.files.map((file) => ({ loc: `${site}/sitemaps/ads-${file.part}.xml`, lastmod: file.lastmod })),
    ]),
  );
}
