import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import type { Ad } from "@/lib/api/ads";
import { PhotoViewer } from "./PhotoViewer";

const photo = (n: number): Ad["photos"][number] => ({
  full: `https://api.test/p${n}/full`,
  screen: `https://api.test/p${n}/screen`,
  medium: `https://api.test/p${n}/medium`,
  thumb: `https://api.test/p${n}/thumb`,
  width: 2048,
  height: 1536,
  screen_width: 1280,
  medium_width: 800,
  thumb_width: 480,
});

const text = (locale: "en" | "si" | "ta") => {
  const a = getDictionary(locale).ad;
  return { photos: a.photos, photo: a.photo, previous: a.previousPhoto, next: a.nextPhoto };
};

describe("an ad's photos, one at a time", () => {
  it("shows the first photo large with arrows and 1/3, and the small photos under it to jump to", () => {
    const markup = renderToStaticMarkup(<PhotoViewer title="Toyota HiAce 2015" photos={[photo(1), photo(2), photo(3)]} t={text("en")} />);

    expect(markup).toContain('aria-label="3 photos"');
    expect(markup).toContain('aria-label="Previous photo"');
    expect(markup).toContain('aria-label="Next photo"');
    expect(markup).toContain('aria-hidden="true">1/3</p>');
    // Each small photo is a button named by its number; the one in view is marked.
    expect(markup.match(/<button type="button" aria-label="Photo \d of 3"/g)).toHaveLength(3);
    expect(markup).toMatch(/aria-label="Photo 1 of 3" aria-current="true"/);
    expect(markup).toContain('src="https://api.test/p2/thumb" alt="" loading="lazy"');
    // The large ones: the cover at once, the rest lazily; with data saver on, only the cover.
    expect(markup).toMatch(/alt="Toyota HiAce 2015 — Photo 1 of 3"[^>]*loading="eager"/);
    expect(markup).toMatch(/alt="Toyota HiAce 2015 — Photo 3 of 3"[^>]*loading="lazy"/);
    expect(markup.match(/data-saver-defer=""/g)).toHaveLength(4);
    expect(audit(markup)).toEqual([]);
  });

  it("has neither arrows nor small photos for one photo, and names them in every language", () => {
    const one = renderToStaticMarkup(<PhotoViewer title="Bike" photos={[photo(1)]} t={text("en")} />);
    expect(one).not.toContain("Next photo");
    expect(one).not.toContain("<button");

    for (const locale of ["si", "ta"] as const) {
      const t = text(locale);
      const markup = renderToStaticMarkup(<PhotoViewer title="Bike" photos={[photo(1), photo(2)]} t={t} />);
      expect(markup).toContain(`aria-label="${t.previous}"`);
      expect(markup).toContain(`aria-label="${t.next}"`);
      expect(markup).not.toContain("{n}");
    }
  });
});
