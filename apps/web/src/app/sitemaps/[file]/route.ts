import { siteUrl } from "@/lib/ads/structured";
import { getSitemapAds, getSitemapPages, getSitemapSellers } from "@/lib/api/sitemap";
import { adUrls, pageUrls, sellerUrls, unavailable, urlsetXml, xmlResponse } from "@/lib/seo/sitemap";

/**
 * One sitemap (K-3-16): `pages.xml` (the static pages, then the results pages with enough ads to
 * be indexed), `sellers.xml` (sellers' profiles with enough live ads, K-2-13), or `ads-<n>.xml` (the live ads of one file, with their cover photos). Every address
 * in the three languages, with hreflang.
 */
export async function GET(_request: Request, { params }: { params: Promise<{ file: string }> }): Promise<Response> {
  const { file } = await params;

  if (file === "pages.xml") {
    const pages = await getSitemapPages();
    return pages === null ? unavailable() : xmlResponse(urlsetXml(pageUrls(pages), siteUrl()));
  }

  if (file === "sellers.xml") {
    const sellers = await getSitemapSellers();
    return sellers === null ? unavailable() : xmlResponse(urlsetXml(sellerUrls(sellers), siteUrl()));
  }

  const part = /^ads-(\d{1,7})\.xml$/.exec(file)?.[1];
  if (part === undefined) return new Response("Not found", { status: 404 });
  const ads = await getSitemapAds(Number(part));
  return ads === null ? unavailable() : xmlResponse(urlsetXml(adUrls(ads), siteUrl()));
}
