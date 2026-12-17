import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { SearchData, SearchFilter } from "@/lib/api/search";
import { Filters } from "./Filters";

function filter(key: string, label: string, kind: SearchFilter["kind"], rest: Partial<SearchFilter> = {}): SearchFilter {
  return { key, label, kind, multiple: kind === "options", depends_on: null, options: [], count: null, selected: false, units: [], unit: null, min: null, max: null, ...rest };
}

/** What the API lists for hybrid cars from 2015, in Sinhala. */
const search: Pick<SearchData, "filters" | "categories" | "category" | "place" | "places"> = {
  category: { slug: "cars", name: "කාර්", path: ["වාහන", "කාර්"], trail: [{ slug: "vehicles", name: "වාහන" }, { slug: "cars", name: "කාර්" }] },
  categories: [],
  place: null,
  places: [],
  filters: [
    filter("price", "මිල", "range"),
    filter("fuel", "ඉන්ධන", "options", {
      selected: true,
      options: [
        { value: "petrol", label: "පෙට්‍රල්", count: 1240, selected: false },
        { value: "hybrid", label: "හයිබ්‍රිඩ්", count: 310, selected: true },
      ],
    }),
    filter("year_made", "නිෂ්පාදිත වර්ෂය", "range", { selected: true, min: 2015 }),
    filter("land_size", "ඉඩම් ප්‍රමාණය", "range", { units: [{ key: "perch", label: "පර්චස්" }, { key: "acre", label: "අක්කර" }] }),
    filter("exchange", "හුවමාරුව", "toggle", { count: 42 }),
  ],
};
const address = { category: "cars", fuel: "hybrid", year_made_min: "2015", page: "2" };

function render(props: Partial<Parameters<typeof Filters>[0]> = {}): string {
  return renderToStaticMarkup(<Filters locale="si" t={getDictionary("si").search} address={address} search={search} idPrefix="side" {...props} />);
}

describe("the filters of a results page (K-3-06)", () => {
  it("draws each value as a link to the search with it chosen or taken off, with its count", () => {
    const markup = render();

    // Choosing petrol adds it and goes back to page 1; the chosen hybrid links to the search without it.
    expect(markup).toContain('href="/si/ads/sri-lanka/cars?fuel=hybrid,petrol&amp;year_made_min=2015"');
    expect(markup).toContain('href="/si/ads/sri-lanka/cars?year_made_min=2015"');
    expect(markup).toContain("1,240");
    // Chosen is said in words, not shown by colour alone.
    expect(markup).toContain(`හයිබ්‍රිඩ්<span class="sr-only"> (${getDictionary("si").search.chosen})</span>`);
    expect(markup).not.toContain(`පෙට්‍රල්<span class="sr-only">`);
    // A yes is one link.
    expect(markup).toContain('href="/si/ads/sri-lanka/cars?exchange=1&amp;fuel=hybrid&amp;year_made_min=2015"');
    // Filter links are not for crawlers to follow.
    expect(markup).toContain('rel="nofollow"');
  });

  it("draws a range as a form that works without scripts and keeps the rest of the search", () => {
    const markup = render();

    // Sent to the category's own path, which holds the category (K-3-14).
    expect(markup).toContain('action="/si/ads/sri-lanka/cars" method="get"');
    expect(markup).not.toContain('type="hidden" name="category"');
    expect(markup).toContain('<input type="hidden" name="fuel" value="hybrid"/>');
    // The year's own bound is in its box, not carried twice; the page is not carried.
    expect(markup).toContain('name="year_made_min" value="2015"');
    // (The price and land forms carry it; the year's own form does not.)
    expect(markup.split('type="hidden" name="year_made_min"')).toHaveLength(3);
    expect(markup).not.toContain('name="page"');
    // Every box has a label tied to it; a field with several units offers them.
    expect(markup).toContain('<label for="side-year_made-min"');
    expect(markup).toContain('id="side-year_made-min"');
    expect(markup).toContain('<select id="side-land_size-unit"');
    expect(markup).toContain('name="land_size_unit"');
    expect(markup).toContain('<option value="acre">අක්කර</option>');
  });

  it("shows chosen bounds in the unit the buyer chose, with that unit still chosen (K-3-06)", () => {
    const t = getDictionary("si").search;
    const land = filter("land_size", "ඉඩම් ප්‍රමාණය", "range", {
      selected: true,
      unit: "acre",
      min: 1,
      max: 2.5,
      units: [
        { key: "perch", label: "පර්චස්" },
        { key: "acre", label: "අක්කර" },
      ],
    });
    const markup = renderToStaticMarkup(<Filters search={{ ...search, filters: [land] }} locale="si" address={{ category: "cars", land_size_min: "1", land_size_max: "2.5", land_size_unit: "acre" }} t={t} idPrefix="side" />);

    expect(markup).toContain('name="land_size_min" value="1"');
    expect(markup).toContain('name="land_size_max" value="2.5"');
    expect(markup).toContain('<option value="acre" selected="">අක්කර</option>');
    expect(markup).not.toContain('<option value="perch" selected="">');
  });

  it("offers to clear one filter or all of them, and the way out of the category", () => {
    const t = getDictionary("si").search;
    const markup = render();

    expect(markup).toContain(`href="/si/ads/sri-lanka/cars?fuel=hybrid"`); // clear the year
    expect(markup).toContain(`href="/si/ads/sri-lanka/cars"`); // clear all
    expect(markup).toContain(t.clearAll);
    expect(markup).toContain(`href="/si/ads"`); // all categories
    expect(markup).toContain(t.allCategories);
  });

  it("lists the categories to narrow to, and no clear-all when nothing is chosen", () => {
    const t = getDictionary("en").search;
    const markup = render({
      locale: "en",
      t,
      address: { q: "toyota", fuel: "hybrid" },
      search: { category: null, categories: [{ slug: "vehicles", name: "Vehicles", count: 12480, icon: "car" }], place: null, places: [], filters: [filter("price", "Price", "range")] },
    });

    // The words stay; a filter of the category left behind does not.
    expect(markup).toContain('href="/en/ads/sri-lanka/vehicles?q=toyota"');
    expect(markup).toContain("12,480");
    expect(markup).toContain(t.rupees);
    expect(markup).not.toContain(t.clearAll);
  });

  it("keeps a long list short until asked, but never hides a chosen value", () => {
    const options = Array.from({ length: 14 }, (_, i) => ({ value: `b${i}`, label: `Brand ${i}`, count: 14 - i, selected: i === 12 }));
    const brands = (chosenLate: boolean) =>
      render({ locale: "en", t: getDictionary("en").search, search: { category: null, categories: [], place: null, places: [], filters: [filter("vehicle_brand", "Brand", "options", { options: options.map((o) => ({ ...o, selected: chosenLate && o.selected })) })] } });

    expect(brands(false)).toContain("<details><summary");
    expect(brands(false)).toContain("Show all 14");
    expect(brands(true)).toContain('<details open=""><summary');
  });

  it("draws the place as a tree: back up to Sri Lanka and the places above, the chosen one, the towns below (K-3-07)", () => {
    const t = getDictionary("en").search;
    const markup = render({
      locale: "en",
      t,
      address: { place: "colombo", category: "cars", fuel: "hybrid", page: "2" },
      search: {
        ...search,
        place: { slug: "colombo", name: "Colombo", level: "district", path: [{ slug: "western-province", name: "Western" }] },
        places: [
          { slug: "nugegoda", name: "Nugegoda", count: 2 },
          { slug: "angulana", name: "Angulana", count: 1 },
        ],
      },
    });

    // Up: all of Sri Lanka keeps the category in the query; a wider place keeps it in the path.
    expect(markup).toContain(`href="/en/ads/sri-lanka/cars?fuel=hybrid">`);
    expect(markup).toContain(t.allPlaces);
    expect(markup).toContain(`href="/en/ads/western-province/cars?fuel=hybrid">`);
    expect(markup).toContain('aria-current="true">Colombo</li>');
    // Down: a town keeps the category and its filters, back on page 1.
    expect(markup).toContain(`href="/en/ads/nugegoda/cars?fuel=hybrid">`);
    // A range form is sent to the place's path and carries only the query.
    expect(markup).toContain('action="/en/ads/colombo/cars" method="get"');
    expect(markup).not.toContain('type="hidden" name="place"');
    expect(markup).not.toContain('type="hidden" name="category"');
  });

  it("offers the distances the API gives around a town, each a link, and none around a district (K-5-14)", () => {
    for (const locale of ["en", "si", "ta"] as const) {
      const t = getDictionary(locale).search;
      const town = { slug: "maharagama", name: "Maharagama", level: "city" as const, path: [{ slug: "western-province", name: "Western" }, { slug: "colombo", name: "Colombo" }] };
      const markup = render({
        locale,
        t,
        address: { place: "maharagama", category: "cars", fuel: "hybrid", radius: "10", page: "2" },
        search: { ...search, place: town, places: [], radius: { km: 10, choices: [5, 10, 25, 50] } },
      });

      expect(markup).toContain(t.distance);
      expect(markup).toContain(t.distanceNone.replace("{place}", "Maharagama"));
      expect(markup).toContain(t.distanceWithin.replace("{km}", "25").replace("{place}", "Maharagama"));
      // Each distance keeps the rest of the search, back on page 1; the town alone drops the distance.
      expect(markup).toContain(`href="/${locale}/ads/maharagama/cars?fuel=hybrid&amp;radius=5"`);
      expect(markup).toContain(`href="/${locale}/ads/maharagama/cars?fuel=hybrid"`);
      expect(markup.match(/aria-current="true" class="[^"]*font-semibold/g)).toHaveLength(1);
      // Another place leaves the distance behind.
      expect(markup).toContain(`href="/${locale}/ads/colombo/cars?fuel=hybrid"`);

      const district = render({ locale, t, address: { place: "colombo" }, search: { ...search, place: { ...town, slug: "colombo", name: "Colombo", level: "district" as const }, radius: { km: null, choices: [] } } });
      expect(district).not.toContain(t.distanceNote);
    }
  });

  it("lists the districts while no place is chosen", () => {
    const markup = render({ locale: "en", t: getDictionary("en").search, address: {}, search: { ...search, category: null, places: [{ slug: "colombo", name: "Colombo", count: 3 }] } });

    expect(markup).toContain(`>${getDictionary("en").search.place}</h3>`);
    expect(markup).toContain('href="/en/ads/colombo">');
    expect(markup).not.toContain(getDictionary("en").search.allPlaces);
  });

  it("gives the two copies on a page their own ids", () => {
    expect(render({ idPrefix: "sheet" })).toContain('id="sheet-price-min"');
  });
});
