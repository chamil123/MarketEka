import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { SavedSearch } from "@/lib/api/savedSearches";
import { readAddress, savedSearchOf, withPathFields } from "@/lib/search/address";
import { SavedSearchList, searchWhat } from "./SavedSearchList";
import { SaveSearchButton } from "./SaveSearchButton";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

const t = getDictionary("en");

describe("saving a results page (K-4-12)", () => {
  it("keeps what the page sent to the API and its address on the site, without the page or the order", () => {
    const sent = readAddress({ q: "axio", fuel: "hybrid,petrol", page: "3", sort: "newest" }, { place: "kandy", category: "cars", item: ["toyota", "toyota_axio"] });
    const here = withPathFields(sent, ["vehicle_brand", "vehicle_model"]);

    expect(savedSearchOf(sent, here)).toEqual({
      address: { category: "cars", fuel: "hybrid,petrol", item: "toyota,toyota_axio", place: "kandy", q: "axio" },
      path: "/ads/kandy/cars/toyota/toyota_axio?fuel=hybrid,petrol&q=axio",
    });
    expect(savedSearchOf(readAddress({}, {}), readAddress({}, {}))).toEqual({ address: {}, path: "/ads" });
  });

  it("offers to save the search, as a button", () => {
    const markup = renderToStaticMarkup(
      <SaveSearchButton locale="en" address={{ q: "axio" }} path="/ads?q=axio" t={{ save: t.savedSearches.save, saved: t.savedSearches.saved, savedNote: t.savedSearches.savedNote, title: t.savedSearches.title, unknown: t.errors.unknown }} />,
    );
    expect(markup).toMatch(/^<button type="button"/);
    expect(markup).toContain(`${t.savedSearches.save}</button>`);
  });
});

describe("the saved searches (K-4-12)", () => {
  const search: SavedSearch = {
    id: "01M8SAVED00000000000000000", path: "/ads/kandy/cars/toyota/toyota_axio?fuel=hybrid", q: "axio", item: ["Toyota", "Axio"],
    category: { slug: "cars", name: "Cars" }, place: { slug: "kandy", name: "Kandy" }, filters: 1, alerts: "daily",
    last_matched_at: "2026-12-05T01:30:00Z", created_at: "2026-12-01T10:00:00Z",
  };
  const render = (searches: SavedSearch[]) => renderToStaticMarkup(<SavedSearchList searches={searches} locale="en" t={t} />);

  it("says what each looks for and where, links its results, and shows its alert", () => {
    const markup = render([search]);
    expect(searchWhat(search, t)).toBe("“axio” · Toyota · Axio · Cars");
    expect(markup).toContain('href="/en/ads/kandy/cars/toyota/toyota_axio?fuel=hybrid"');
    expect(markup).toContain(" · Kandy");
    expect(markup).toContain(" · +1 filters");
    expect(markup).toContain(t.savedSearches.alertsOn);
    expect(markup).toContain(t.savedSearches.toggleOff);
    expect(markup).toContain(t.savedSearches.remove);
  });

  it("names a search of everything, everywhere, with its alert off", () => {
    const markup = render([{ ...search, q: "", item: [], category: null, place: null, filters: 0, alerts: "off", last_matched_at: null }]);
    expect(markup).toContain(t.savedSearches.everything);
    expect(markup).toContain(t.search.allPlaces);
    expect(markup).toContain(t.savedSearches.alertsOff);
    expect(markup).toContain(t.savedSearches.toggleOn);
    expect(markup).not.toContain("filters");
  });

  it("says when nothing is saved", () => {
    expect(render([])).toContain(t.savedSearches.empty);
  });
});
