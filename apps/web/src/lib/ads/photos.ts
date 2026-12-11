import type { Ad } from "@/lib/api/ads";

type Photo = Ad["photos"][number];

/**
 * The ad page shows its photos at most 48rem wide (the page's column), else the screen's width:
 * what `sizes` tells the browser, so it picks the smallest size that is sharp enough.
 */
export const AD_PHOTO_SIZES = "(min-width: 48rem) 48rem, 100vw";

/**
 * Which file of a photo the page loads (K-3-19). The API gives four sizes: the thumbnail (480 px),
 * medium (800 px), the one for screens (1280 px) and the master (2048 px). The browser takes the
 * smallest that is sharp enough: most phones (412 px at 1.75×, 360 px at 2×) need about 720 px and
 * take medium, about 60 KB; sharper ones need about 1,100 px and take the screen size, about
 * 190 KB. The master is twice the page's image budget (12 §2.2: 250 KB above the fold), so it is
 * offered only when a photo has no screen size (processed before it existed).
 */
export function photoSources(photo: Photo): { src: string; srcSet: string | undefined } {
  const candidates: [string | null, number | null][] = [
    [photo.thumb, photo.thumb_width],
    [photo.medium, photo.medium_width],
    photo.screen ? [photo.screen, photo.screen_width] : [photo.full, photo.width],
  ];
  const srcSet = candidates
    .filter((c): c is [string, number] => c[0] !== null && c[1] !== null)
    .map(([url, width]) => `${url} ${width}w`)
    .join(", ");

  return { src: photo.screen ?? photo.full ?? photo.thumb ?? "", srcSet: srcSet || undefined };
}
