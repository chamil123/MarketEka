import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { SearchBox } from "./SearchBox";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn() }) }));

describe("the search box (K-3-10)", () => {
  it("searches within the page's category, place, filters and order, with a label, without scripts", () => {
    const t = getDictionary("si").search;
    const markup = renderToStaticMarkup(<SearchBox locale="si" t={t} address={{ q: "axio", place: "kandy", category: "cars", fuel: "hybrid", sort: "newest", page: "3" }} />);

    expect(markup).toContain('action="/si/ads/kandy/cars"');
    expect(markup).toContain('role="search"');
    expect(markup).toContain('method="get"');
    expect(markup).toContain('<input type="hidden" name="fuel" value="hybrid"/>');
    expect(markup).toContain('<input type="hidden" name="sort" value="newest"/>');
    // The words are typed, not carried; the place and category are in the path; back on page 1.
    expect(markup).not.toContain('type="hidden" name="q"');
    expect(markup).not.toContain('name="page"');
    expect(markup).not.toContain('type="hidden" name="category"');
    expect(markup).toContain(`<label for="search-words" class="block font-semibold">${t.box}</label>`);
    expect(markup).toContain('name="q"');
    expect(markup).toContain('value="axio"');
  });

  it("is a combobox whose list of suggestions is closed until the buyer types (K-3-09)", () => {
    const t = getDictionary("en").search;
    const markup = renderToStaticMarkup(<SearchBox locale="en" t={t} address={{}} />);

    expect(markup).toContain('role="combobox"');
    expect(markup).toContain('aria-autocomplete="list"');
    expect(markup).toContain('aria-expanded="false"');
    const list = markup.match(/aria-controls="([^"]+)"/)?.[1];
    expect(list).toBeTruthy();
    expect(markup).toContain(`id="${list}" role="listbox" aria-label="${t.suggestions}" hidden=""`);
    expect(markup).not.toContain('role="option"');
  });
});
