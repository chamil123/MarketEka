import { cacheLife } from "next/cache";
import { publicApi } from "./public";
import type { paths } from "./schema";

type Data<P extends keyof paths> = paths[P] extends { get: { responses: { 200: { content: { "application/json": { data: infer D } } } } } } ? D : never;

export type SitemapFiles = Data<"/sitemap/ads">;
export type SitemapAd = Data<"/sitemap/ads/{part}">[number];
export type SitemapPage = Data<"/sitemap/pages">[number];
export type SitemapSeller = Data<"/sitemap/sellers">[number];

/**
 * The data of the XML sitemaps (K-3-16). The same in every language, so asked in English; cached
 * for minutes (ads) or an hour (pages), and for seconds when there is no answer, which the sitemap
 * reports as unavailable rather than as an empty list.
 */
export async function getSitemapFiles(): Promise<SitemapFiles | null> {
  "use cache";

  let files: SitemapFiles | null = null;
  try {
    const { data } = await publicApi("en").GET("/sitemap/ads", { signal: AbortSignal.timeout(10_000) });
    files = data ? data.data : null;
  } catch {
    files = null;
  }
  if (files === null) cacheLife("seconds");
  else cacheLife("minutes");
  return files;
}

export async function getSitemapAds(part: number): Promise<SitemapAd[] | null> {
  "use cache";

  let ads: SitemapAd[] | null = null;
  try {
    const { data } = await publicApi("en").GET("/sitemap/ads/{part}", { params: { path: { part } }, signal: AbortSignal.timeout(20_000) });
    ads = data ? data.data : null;
  } catch {
    ads = null;
  }
  if (ads === null) cacheLife("seconds");
  else cacheLife("minutes");
  return ads;
}

export async function getSitemapPages(): Promise<SitemapPage[] | null> {
  "use cache";

  let pages: SitemapPage[] | null = null;
  try {
    const { data } = await publicApi("en").GET("/sitemap/pages", { signal: AbortSignal.timeout(20_000) });
    pages = data ? data.data : null;
  } catch {
    pages = null;
  }
  if (pages === null) cacheLife("seconds");
  else cacheLife("hours");
  return pages;
}

/** The sellers whose profile may be indexed (K-2-13): enough live ads, an active account. */
export async function getSitemapSellers(): Promise<SitemapSeller[] | null> {
  "use cache";

  let sellers: SitemapSeller[] | null = null;
  try {
    const { data } = await publicApi("en").GET("/sitemap/sellers", { signal: AbortSignal.timeout(20_000) });
    sellers = data ? data.data : null;
  } catch {
    sellers = null;
  }
  if (sellers === null) cacheLife("seconds");
  else cacheLife("hours");
  return sellers;
}
