import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { SortLinks } from "./SortLinks";

describe("the order of the results (K-3-08)", () => {
  it("links to each order of the same search, and marks the chosen one in words and with a tick", () => {
    const t = getDictionary("ta").search;
    const markup = renderToStaticMarkup(<SortLinks locale="ta" t={t} address={{ place: "kandy", category: "cars", fuel: "hybrid", page: "2", sort: "newest" }} current="newest" />);

    expect(markup).toContain(`aria-label="${t.sort}"`);
    // The default order is left out of the address; every link goes back to page 1.
    expect(markup).toContain('href="/ta/ads/kandy/cars?fuel=hybrid"');
    expect(markup).toContain('href="/ta/ads/kandy/cars?fuel=hybrid&amp;sort=price_asc"');
    expect(markup).toContain('href="/ta/ads/kandy/cars?fuel=hybrid&amp;sort=price_desc"');
    expect(markup).not.toContain("page=");
    // Only the chosen order is current, with its tick.
    expect(markup.match(/aria-current="true"/g)).toHaveLength(1);
    expect(markup).toMatch(new RegExp(`aria-current="true"[^>]*><svg[^]*?</svg>${t.sorts.newest}</a>`));
    for (const label of Object.values(t.sorts)) expect(markup).toContain(label);
  });
});
