"use client";

import { useEffect, useRef, useState } from "react";
import { Icon } from "@/components/ui/Icon";
import { cx } from "@/components/ui/cx";
import { fill } from "@/i18n/fill";
import { AD_PHOTO_SIZES, photoSources } from "@/lib/ads/photos";
import type { Ad } from "@/lib/api/ads";

type Photo = Ad["photos"][number];

export type PhotoViewerText = {
  /** "{count} photos": the list's name. */
  photos: string;
  /** "Photo {n} of {total}" */
  photo: string;
  previous: string;
  next: string;
};

/**
 * An ad's photos one at a time (09 §5.4): the photo large, with previous and next arrows and
 * "3/5" on it, and a row of small photos under it to jump to one. Swiped on a phone: the large
 * photos are a scroll-snapped row, which works before the script loads and without it. The
 * first is the cover and loads at once; the others when they come near. With data saver on
 * (K-4-23), only the cover shows, without arrows or small photos, until "Show all photos".
 */
export function PhotoViewer({
  title,
  photos,
  t,
}: {
  title: string;
  photos: Photo[];
  t: PhotoViewerText;
}) {
  const strip = useRef<HTMLOListElement>(null);
  const thumbs = useRef<HTMLUListElement>(null);
  const [current, setCurrent] = useState(0);
  const total = photos.length;

  // The photo in view follows the row's scroll: a swipe, an arrow, a small photo.
  useEffect(() => {
    const row = strip.current;
    if (!row) return;
    const onScroll = () => {
      const index =
        row.clientWidth > 0 ? Math.round(row.scrollLeft / row.clientWidth) : 0;
      setCurrent(Math.min(total - 1, Math.max(0, index)));
    };
    row.addEventListener("scroll", onScroll, { passive: true });
    return () => row.removeEventListener("scroll", onScroll);
  }, [total]);

  // Keeps the small photo of the one in view inside its row, without moving the page.
  useEffect(() => {
    const row = thumbs.current;
    const item = row?.children[current] as HTMLElement | undefined;
    if (!row || !item) return;
    if (item.offsetLeft < row.scrollLeft) row.scrollLeft = item.offsetLeft;
    else if (
      item.offsetLeft + item.offsetWidth >
      row.scrollLeft + row.clientWidth
    )
      row.scrollLeft = item.offsetLeft + item.offsetWidth - row.clientWidth;
  }, [current]);

  const show = (index: number) => {
    const row = strip.current;
    if (!row) return;
    const next = (index + total) % total;
    const still = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    row.scrollTo({
      left: next * row.clientWidth,
      behavior: still ? "auto" : "smooth",
    });
    setCurrent(next);
  };

  return (
    <>
      <div className="relative">
        <ol
          ref={strip}
          className="flex snap-x snap-mandatory overflow-x-auto overscroll-x-contain rounded-2xl [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
          aria-label={fill(t.photos, { count: total })}
        >
          {photos.map((photo, index) => (
            <li
              key={photo.full ?? index}
              className="w-full shrink-0 snap-center"
              data-saver-defer={index === 0 ? undefined : ""}
            >
              {/* Links from the API or the storage, already sized (three sizes, K-3-19): not for Next.js's image optimiser. */}
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img
                {...photoSources(photo)}
                sizes={AD_PHOTO_SIZES}
                alt={`${title} — ${fill(t.photo, { n: index + 1, total })}`}
                width={photo.width ?? undefined}
                height={photo.height ?? undefined}
                loading={index === 0 ? "eager" : "lazy"}
                fetchPriority={index === 0 ? "high" : undefined}
                decoding="async"
                className="aspect-[4/3] w-full bg-page-tint object-contain"
              />
            </li>
          ))}
        </ol>
        {total > 1 ? (
          <div data-saver-defer="">
            <button
              type="button"
              onClick={() => show(current - 1)}
              aria-label={t.previous}
              className="absolute top-1/2 left-2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-bg/85 text-fg shadow-card hover:bg-bg focus-visible:outline-2 focus-visible:outline-primary"
            >
              <Icon name="chevronLeft" className="size-6" />
            </button>
            <button
              type="button"
              onClick={() => show(current + 1)}
              aria-label={t.next}
              className="absolute top-1/2 right-2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-bg/85 text-fg shadow-card hover:bg-bg focus-visible:outline-2 focus-visible:outline-primary"
            >
              <Icon name="chevronRight" className="size-6" />
            </button>
            <p
              className="absolute right-2 bottom-2 rounded-full bg-black/65 px-2.5 py-0.5 text-sm font-semibold text-white tabular-nums"
              aria-hidden="true"
            >
              {current + 1}/{total}
            </p>
          </div>
        ) : null}
      </div>
      {total > 1 ? (
        // The data saver's "show" puts back the browser's own display on what it hid (globals.css):
        // a plain block here, so the row inside keeps its flex and stays one line across.
        <div data-saver-defer="">
          <ul
            ref={thumbs}
            className="relative flex flex-row flex-nowrap gap-2 overflow-x-auto px-0.5 py-1 [scrollbar-width:thin]"
          >
            {photos.map((photo, index) => (
              <li key={photo.full ?? index} className="shrink-0">
                <button
                  type="button"
                  onClick={() => show(index)}
                  aria-label={fill(t.photo, { n: index + 1, total })}
                  aria-current={index === current ? "true" : undefined}
                  className={cx(
                    "block overflow-hidden rounded-lg border-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary",
                    index === current
                      ? "border-primary"
                      : "border-transparent opacity-75 hover:opacity-100",
                  )}
                >
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img
                    src={photo.thumb ?? photoSources(photo).src}
                    alt=""
                    loading="lazy"
                    decoding="async"
                    className="h-14 w-20 object-cover sm:h-16 sm:w-24"
                  />
                </button>
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </>
  );
}
