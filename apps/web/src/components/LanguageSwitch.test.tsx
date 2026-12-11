import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { LanguageLinks } from "./LanguageSwitch";

const html = (pathname?: string) => renderToStaticMarkup(<LanguageLinks current="ta" label="மொழி" pathname={pathname} />);
const part = (markup: string, open: string, close: string) => {
  const start = markup.indexOf(open);
  if (start < 0) throw new Error(`${open} is not in the markup`);
  return markup.slice(start, markup.indexOf(close, start) + close.length);
};
const hrefs = (markup: string) => [...markup.matchAll(/<a [^>]*href="([^"]+)"/g)].map((m) => m[1]);

describe("the language switch (09 §2)", () => {
  it("is one button on phones, naming the current language, that opens the three in their own names", () => {
    const phone = part(html("/ta/ads/kandy"), "<details", "</details>");

    expect(phone).toContain('class="relative sm:hidden"');
    expect(phone).toContain('aria-label="மொழி: தமிழ்"');
    expect(phone).toContain(">English<");
    expect(phone).toContain(">සිංහල<");
    expect(phone).toContain(">தமிழ்<");
    expect(hrefs(phone)).toEqual(["/en/ads/kandy", "/si/ads/kandy", "/ta/ads/kandy"]);
  });

  it("shows the three side by side from 40 rem, keeping the visitor on the same page", () => {
    const wide = part(html("/ta/ads/kandy"), '<nav aria-label="மொழி" data-topbar-lang', "</nav>");

    expect(wide).toContain("hidden");
    expect(wide).toContain("sm:flex");
    expect(hrefs(wide)).toEqual(["/en/ads/kandy", "/si/ads/kandy", "/ta/ads/kandy"]);
  });

  it("marks the current language in both, and in each language's own tag", () => {
    const markup = html("/ta/ads/kandy");

    expect(markup.match(/aria-current="true"/g)).toHaveLength(2);
    expect(markup).toMatch(/<a [^>]*lang="si"[^>]*>සිංහල</);
  });

  it("leads to each language's home page before the address is known", () => {
    expect(hrefs(html())).toEqual(["/en", "/si", "/ta", "/en", "/si", "/ta"]);
  });
});
