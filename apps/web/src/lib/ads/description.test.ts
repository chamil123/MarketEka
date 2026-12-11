import { renderToStaticMarkup } from "react-dom/server";
import { createElement } from "react";
import { describe, expect, it } from "vitest";
import { Description } from "@/components/ad/Description";
import { FormatToolbar } from "@/components/post/FormatToolbar";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import { parseDescription, plainDescription, toggleBold, toggleList } from "./description";

describe("an ad's description with bold words and lists", () => {
  it("reads paragraphs, line breaks, bulleted and numbered lists and bold words from the marks", () => {
    const text = ["**One owner**, full service record.", "Never in an accident.", "", "Comes with:", "- 2 keys", "• the **original** book", "", "3. Leather seats", "4) Sunroof"].join("\n");

    expect(parseDescription(text)).toEqual([
      {
        kind: "paragraph",
        lines: [
          [
            { text: "One owner", bold: true },
            { text: ", full service record.", bold: false },
          ],
          [{ text: "Never in an accident.", bold: false }],
        ],
      },
      { kind: "paragraph", lines: [[{ text: "Comes with:", bold: false }]] },
      {
        kind: "bullets",
        items: [
          [{ text: "2 keys", bold: false }],
          [
            { text: "the ", bold: false },
            { text: "original", bold: true },
            { text: " book", bold: false },
          ],
        ],
      },
      { kind: "numbers", start: 3, items: [[{ text: "Leather seats", bold: false }], [{ text: "Sunroof", bold: false }]] },
    ]);
  });

  it("shows marks that do not pair up as typed, and draws only text: no HTML gets through", () => {
    expect(parseDescription("Price ** negotiable")).toEqual([{ kind: "paragraph", lines: [[{ text: "Price ** negotiable", bold: false }]] }]);
    expect(parseDescription("2*3 = 6")).toEqual([{ kind: "paragraph", lines: [[{ text: "2*3 = 6", bold: false }]] }]);

    const markup = renderToStaticMarkup(createElement(Description, { text: '**<script>alert(1)</script>**\n- <a href="x">y</a>', lang: "si" }));
    expect(markup).toBe('<div class="space-y-3 leading-relaxed" lang="si"><p><strong>&lt;script&gt;alert(1)&lt;/script&gt;</strong></p><ul class="list-disc space-y-1 ps-6"><li>&lt;a href=&quot;x&quot;&gt;y&lt;/a&gt;</li></ul></div>');
  });

  it("gives the words without the marks for a page's summary", () => {
    expect(plainDescription("**One owner**.\n- 2 keys\n1. Sunroof")).toBe("One owner. 2 keys Sunroof");
  });

  it("makes the selection bold, and plain again; with nothing selected, puts the cursor between the marks", () => {
    expect(toggleBold("A clean car", 2, 7)).toEqual({ value: "A **clean** car", start: 4, end: 9 });
    expect(toggleBold("A **clean** car", 4, 9)).toEqual({ value: "A clean car", start: 2, end: 7 });
    // Spaces stay outside the marks.
    expect(toggleBold("A clean car", 1, 8).value).toBe("A **clean** car");
    expect(toggleBold("Hello ", 6, 6)).toEqual({ value: "Hello ****", start: 8, end: 8 });
  });

  it("makes the selected lines a list, and plain lines again; an empty line gets the mark", () => {
    const text = "Intro\nTwo keys\nService book\nEnd";
    const bullets = toggleList(text, 7, 20, "bullets");
    expect(bullets.value).toBe("Intro\n- Two keys\n- Service book\nEnd");
    expect(toggleList(bullets.value, bullets.start, bullets.end, "bullets").value).toBe(text);
    // A bulleted list becomes a numbered one.
    expect(toggleList(bullets.value, bullets.start, bullets.end, "numbers").value).toBe("Intro\n1. Two keys\n2. Service book\nEnd");
    expect(toggleList("", 0, 0, "bullets")).toEqual({ value: "- ", start: 2, end: 2 });
    expect(toggleList("Line\n", 5, 5, "numbers")).toEqual({ value: "Line\n1. ", start: 8, end: 8 });
  });

  it("offers bold and the two lists above the description box, named in every language", () => {
    for (const locale of ["en", "si", "ta"] as const) {
      const f = getDictionary(locale).post.details.format;
      const markup = renderToStaticMarkup(createElement(FormatToolbar, { target: { current: null }, value: "", onChange: () => undefined, t: f }));
      expect(markup).toContain(`role="toolbar" aria-label="${f.label}"`);
      for (const name of [f.bold, f.bullets, f.numbers]) expect(markup).toContain(`aria-label="${name}"`);
      expect(audit(markup)).toEqual([]);
    }
  });
});
