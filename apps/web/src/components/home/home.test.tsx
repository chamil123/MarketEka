import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { FooterLanguageLinks } from "@/components/LanguageSwitch";
import { AdCard } from "@/components/search/AdCard";
import { SiteFooter } from "@/components/shell/SiteFooter";
import { LOCALE_NAMES, LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { CategoryChips } from "./CategoryChips";

// The heart on each card asks the router (K-4-11).
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/si" }));

describe("the home page (K-3-11)", () => {
  it("shows the categories as cards with their counts: the first rows in view, the rest under More, all of them on a wide screen", () => {
    const t = getDictionary("si");
    const categories = Array.from({ length: 10 }, (_, i) => ({ slug: `c${i}`, name: `ප්‍රවර්ගය ${i}`, count: 1000 * (10 - i) }));
    const markup = renderToStaticMarkup(<CategoryChips locale="si" t={t} categories={categories} />);
    const [inView, folded] = markup.split("<details");
    // The tile's class, "" for none, or null where it is not in the list.
    const item = (html: string, slug: string) => {
      const match = html.match(new RegExp(`<li( class="([^"]*)")?><a [^>]*href="/si/ads/sri-lanka/${slug}"`));
      return match ? (match[2] ?? "") : null;
    };

    expect(markup).toContain("10,000");
    // Phone: six in view; tablet: eight; wide: all ten, and no More.
    expect(item(inView, "c5")).toBe("");
    expect(item(inView, "c6")).toBe("hidden md:block");
    expect(item(inView, "c9")).toBe("hidden lg:block");
    expect(folded).toContain(t.home.moreCategories);
    expect(folded).toMatch(/^ class="lg:hidden"/);
    expect(item(folded, "c5")).toBeNull();
    expect(item(folded, "c6")).toBe("md:hidden");
    expect(item(folded, "c9")).toBe("");
  });

  it("draws each category's own icon on its card", () => {
    const drawing = { key: "car", label: "Car", view_box: "0 0 48 48", shapes: [{ el: "circle", cx: "24", cy: "24", r: "20", fill: "#ef4444" }] };
    const markup = renderToStaticMarkup(<CategoryChips locale="en" t={getDictionary("en")} categories={[{ slug: "vehicles", name: "Vehicles", count: 3, drawing }]} />);

    expect(markup).toContain('<circle cx="24" cy="24" r="20" fill="#ef4444"></circle>');
  });

  it("shows a category without a count, and no More for a short list", () => {
    const markup = renderToStaticMarkup(<CategoryChips locale="en" t={getDictionary("en")} categories={[{ slug: "vehicles", name: "Vehicles", count: null }]} />);

    expect(markup).toContain(">Vehicles</span>");
    expect(markup).not.toContain(getDictionary("en").search.found.replace("{count}", ""));
    expect(markup).not.toContain("<details>");
  });

  it("draws a card with its photo on top in the two-column grid", () => {
    const t = getDictionary("en");
    const ad = {
      id: "01JD6S1E7Y0000000000000000", slug: "honda-fit", title: "Honda Fit", text_lang: "en" as const, ad_type: "sell" as const,
      price: null, place: null, facts: [], photo: null, photo_count: 0, seller_kind: "private", seller_phone_verified: true, seller_verified_business: false, urgent: false, reserved: false, published_at: null,
    };
    const grid = renderToStaticMarkup(<AdCard ad={ad} locale="en" t={t} now={new Date()} layout="grid" />);
    const list = renderToStaticMarkup(<AdCard ad={ad} locale="en" t={t} now={new Date()} />);

    expect(grid).not.toContain("w-32");
    expect(grid).toContain("flex-col");
    expect(list).toContain("w-32");
  });
});

describe("the site's footer", () => {
  it("links to the pages that exist, in the page's language", () => {
    const t = getDictionary("ta");
    const markup = renderToStaticMarkup(<SiteFooter locale="ta" t={t} />);

    expect(markup).toContain(`aria-label="${t.footer.label}"`);
    expect(markup).toContain(`href="/ta/rules">${t.rules.title}</a>`);
    expect(markup).toContain(`href="/ta/terms">${t.legal.terms}</a>`);
    expect(markup).toContain(`href="/ta/privacy">${t.legal.privacy}</a>`);
  });

  it("names the three languages in their own script, each to the same page in that language", () => {
    const t = getDictionary("si");
    const markup = renderToStaticMarkup(<SiteFooter locale="si" t={t} />);
    const languages = markup.slice(markup.indexOf(`aria-label="${t.language}"`));

    for (const locale of LOCALES) {
      expect(languages).toMatch(new RegExp(`hrefLang="${locale}" lang="${locale}"[^>]*href="/${locale}">${LOCALE_NAMES[locale].name}</a>`));
    }
    expect(languages).toMatch(/hrefLang="si" lang="si" aria-current="true"/);
    expect(languages).not.toMatch(/hrefLang="(en|ta)" lang="\1" aria-current/);
  });

  it("links each language's home page before the address is known", () => {
    const markup = renderToStaticMarkup(<FooterLanguageLinks current="en" label="Language" />);

    expect(markup).toMatch(/hrefLang="ta" lang="ta"[^>]*href="\/ta">/);
    expect(markup).toMatch(/hrefLang="en" lang="en" aria-current="true"[^>]*href="\/en">/);
  });
});
