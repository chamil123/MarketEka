"use client";

import { useEffect, useState } from "react";
import { Button } from "@/components/ui/Button";

/** The cache the service worker keeps pages in (public/sw.js, PAGES). */
export const PAGES_CACHE = "marketeka-pages-v1";

export type KeptPage = { path: string; title: string };

/** A kept page's title, from its HTML: the text of <title>, without " · Marketeka". */
export function pageTitle(html: string, brand: string): string | null {
  const raw = /<title[^>]*>([^<]*)<\/title>/i.exec(html)?.[1]?.trim();
  if (!raw) return null;
  const text = raw.replace(/&amp;/g, "&").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&quot;/g, '"').replace(/&#x27;|&#39;/g, "'");
  const suffix = ` · ${brand}`;
  return text.endsWith(suffix) ? text.slice(0, -suffix.length) : text;
}

/**
 * On the offline page (K-4-23): the pages of this language kept on the device, newest first, so
 * they can be read again without a connection. Nothing when the browser keeps none.
 */
export function KeptPages({ locale, brand, heading, none }: { locale: string; brand: string; heading: string; none: string }) {
  const [pages, setPages] = useState<KeptPage[] | null>(null);

  useEffect(() => {
    let live = true;
    (async () => {
      if (!("caches" in window)) return setPages([]);
      const cache = await caches.open(PAGES_CACHE);
      const found: KeptPage[] = [];
      for (const request of [...(await cache.keys())].reverse()) {
        const path = new URL(request.url).pathname;
        if (!path.startsWith(`/${locale}/ad/`)) continue;
        const title = pageTitle(await ((await cache.match(request))?.text() ?? Promise.resolve("")), brand);
        if (title) found.push({ path, title });
      }
      if (live) setPages(found);
    })().catch(() => live && setPages([]));
    return () => {
      live = false;
    };
  }, [locale, brand]);

  if (pages === null) return null;
  if (pages.length === 0) return <p className="text-muted">{none}</p>;

  return (
    <section className="space-y-2" aria-labelledby="kept-pages">
      <h2 id="kept-pages" className="font-semibold">
        {heading}
      </h2>
      <ul className="space-y-1">
        {pages.map((page) => (
          <li key={page.path}>
            {/* A full load, so the service worker answers it from the device. */}
            <a href={page.path} className="inline-flex min-h-11 items-center text-primary underline">
              {page.title}
            </a>
          </li>
        ))}
      </ul>
    </section>
  );
}

/** "Try again": loads the page the visitor wanted, now that the connection may be back. */
export function RetryButton({ label }: { label: string }) {
  return (
    <Button type="button" onClick={() => window.location.reload()}>
      {label}
    </Button>
  );
}
