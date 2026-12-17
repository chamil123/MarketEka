import { describe, expect, it } from "vitest";
import type { SearchFilter } from "@/lib/api/search";
import { carried, chosenCount, clearFilter, clearFilters, inCategory, inPlace, isSlug, readAddress, searchHref, searchPath, toggleValue, toggleYes, withPage, withRadius, withSort, withWords } from "./address";

function filter(key: string, kind: SearchFilter["kind"], rest: Partial<SearchFilter> = {}): SearchFilter {
  return { key, label: key, kind, multiple: kind === "options", depends_on: null, options: [], count: null, selected: false, units: [], unit: null, min: null, max: null, ...rest };
}

const brand = filter("vehicle_brand", "options", { selected: true });
const model = filter("vehicle_model", "options", { depends_on: "vehicle_brand", selected: true });
const fuel = filter("fuel", "options");
const adType = filter("ad_type", "options", { multiple: false });
const exchange = filter("exchange", "toggle");
const year = filter("year_made", "range", { selected: true });
const filters = [adType, brand, model, fuel, year, exchange];

describe("the address of a results page (K-3-06)", () => {
  it("reads the query as plain values, dropping what cannot be a filter", () => {
    expect(
      readAddress({
        q: "  toyota  ",
        fuel: ["hybrid", "petrol"],
        year_made_min: "",
        price_min: "4,500,000",
        price_max: "cheap",
        page: "1",
        "Bad-Key": "x",
        long: "x".repeat(401),
        missing: undefined,
      }),
    ).toEqual({ q: "toyota", fuel: "hybrid", price_min: "4500000" });
    expect(readAddress({ page: "3", category: "cars" })).toEqual({ category: "cars", page: "3" });
  });

  it("writes one address for one search, in each language, with readable commas", () => {
    expect(searchHref("si", {})).toBe("/si/ads");
    expect(searchHref("ta", { fuel: "hybrid,petrol", category: "cars", q: "டொயோட்டா கார்" })).toBe(
      `/ta/ads/sri-lanka/cars?fuel=hybrid,petrol&q=${encodeURIComponent("டொயோட்டா").replaceAll("%20", "+")}+${encodeURIComponent("கார்")}`,
    );
  });

  it("chooses a value and takes it off, back on page 1", () => {
    const address = { category: "cars", fuel: "hybrid", page: "3" };

    expect(toggleValue(address, filters, fuel, "petrol")).toEqual({ category: "cars", fuel: "hybrid,petrol" });
    expect(toggleValue(address, filters, fuel, "hybrid")).toEqual({ category: "cars" });
    // One kind of ad at a time: another choice replaces it.
    expect(toggleValue({ ad_type: "sell" }, filters, adType, "wanted")).toEqual({ ad_type: "wanted" });
    expect(toggleValue({ ad_type: "sell" }, filters, adType, "sell")).toEqual({});
  });

  it("takes off what depended on a filter with it", () => {
    const address = { category: "cars", vehicle_brand: "toyota,honda", vehicle_model: "toyota_axio", fuel: "hybrid" };

    // The models go when a brand is taken off; adding a brand keeps them.
    expect(toggleValue(address, filters, brand, "honda")).toEqual({ category: "cars", vehicle_brand: "toyota", fuel: "hybrid" });
    expect(toggleValue(address, filters, brand, "nissan")).toEqual({ ...address, vehicle_brand: "toyota,honda,nissan" });
    expect(clearFilter(address, filters, brand)).toEqual({ category: "cars", fuel: "hybrid" });
  });

  it("switches a yes, clears a range, and clears everything but the words, category and place", () => {
    const address = { q: "axio", category: "cars", place: "colombo", exchange: "1", year_made_min: "2015", year_made_unit: "x", price_max: "7000000", page: "2" };

    expect(toggleYes({ category: "cars" }, exchange)).toEqual({ category: "cars", exchange: "1" });
    expect(toggleYes(address, { ...exchange, selected: true })).not.toHaveProperty("exchange");
    expect(clearFilter(address, filters, year)).toEqual({ q: "axio", category: "cars", place: "colombo", exchange: "1", price_max: "7000000" });
    expect(clearFilters(address)).toEqual({ q: "axio", category: "cars", place: "colombo" });
  });

  it("leaves a category's filters behind when the category changes", () => {
    const address = { q: "axio", category: "cars", place: "colombo", fuel: "hybrid", page: "2" };

    expect(inCategory(address, "vans")).toEqual({ q: "axio", place: "colombo", category: "vans" });
    expect(inCategory(address, null)).toEqual({ q: "axio", place: "colombo" });
  });

  it("carries the rest of the search through a range form", () => {
    // The category is in the form's path (K-3-14), not carried.
    expect(carried({ q: "axio", category: "cars", fuel: "hybrid", year_made_min: "2015", year_made_max: "2020", page: "4" }, year)).toEqual([
      ["fuel", "hybrid"],
      ["q", "axio"],
    ]);
  });

  it("puts a place, and the category with it, in the path (K-3-07)", () => {
    expect(searchHref("en", { place: "colombo" })).toBe("/en/ads/colombo");
    expect(searchHref("si", { place: "kandy", category: "cars", fuel: "hybrid", q: "axio" })).toBe("/si/ads/kandy/cars?fuel=hybrid&q=axio");
    // Without a place, a category's path says all of Sri Lanka (K-3-14).
    expect(searchHref("ta", { category: "cars" })).toBe("/ta/ads/sri-lanka/cars");
    expect(searchPath("en", { place: "kandy", category: "cars", fuel: "hybrid" })).toBe("/en/ads/kandy/cars");
  });

  it("reads the place and category from the path, never a place from the query", () => {
    expect(readAddress({ place: "kandy", category: "vans", fuel: "hybrid" }, { place: "colombo", category: "cars" })).toEqual({ place: "colombo", category: "cars", fuel: "hybrid" });
    expect(readAddress({ place: "kandy", category: "cars" })).toEqual({ category: "cars" });
    expect(readAddress({ category: "cars" }, { place: "colombo" })).toEqual({ place: "colombo", category: "cars" });
  });

  it("moves to another place keeping the words, the category and its filters", () => {
    const address = { q: "axio", place: "colombo", category: "cars", fuel: "hybrid", page: "3" };

    expect(inPlace(address, "kandy")).toEqual({ q: "axio", place: "kandy", category: "cars", fuel: "hybrid" });
    expect(inPlace(address, null)).toEqual({ q: "axio", category: "cars", fuel: "hybrid" });
    // Clearing the filters or the category keeps the place.
    expect(clearFilters(address)).toEqual({ q: "axio", place: "colombo", category: "cars" });
    expect(inCategory(address, null)).toEqual({ q: "axio", place: "colombo" });
  });

  it("adds a distance around a town, takes it off, and leaves it behind in another place (K-5-14)", () => {
    const address = { q: "axio", place: "maharagama", category: "cars", fuel: "hybrid", page: "3" };

    expect(withRadius(address, 10)).toEqual({ q: "axio", place: "maharagama", category: "cars", fuel: "hybrid", radius: "10" });
    expect(withRadius({ ...address, radius: "10" }, 25).radius).toBe("25");
    expect(withRadius({ ...address, radius: "10" }, null)).toEqual({ q: "axio", place: "maharagama", category: "cars", fuel: "hybrid" });
    expect(inPlace({ ...address, radius: "10" }, "colombo")).toEqual({ q: "axio", place: "colombo", category: "cars", fuel: "hybrid" });
    expect(searchHref("en", withRadius(address, 5))).toBe("/en/ads/maharagama/cars?fuel=hybrid&q=axio&radius=5");
  });

  it("knows a slug", () => {
    expect(["colombo", "kandy-city", "western-province", "colombo-5"].every(isSlug)).toBe(true);
    expect(["", "Colombo", "../etc", "කොළඹ", "-x", "a".repeat(97)].some(isSlug)).toBe(false);
  });

  it("changes the order back on page 1, leaving the default out, and keeps it through filter changes (K-3-08)", () => {
    const address = { place: "kandy", category: "cars", fuel: "hybrid", page: "3" };

    expect(withSort(address, "price_asc")).toEqual({ place: "kandy", category: "cars", fuel: "hybrid", sort: "price_asc" });
    expect(withSort({ ...address, sort: "newest" }, "relevance")).toEqual({ place: "kandy", category: "cars", fuel: "hybrid" });
    expect(searchHref("en", withSort(address, "newest"))).toBe("/en/ads/kandy/cars?fuel=hybrid&sort=newest");
    // Clearing the filters, or moving to another category or place, keeps the order.
    const sorted = { ...address, sort: "newest" };
    expect(clearFilters(sorted)).toEqual({ place: "kandy", category: "cars", sort: "newest" });
    expect(inCategory(sorted, "vans")).toEqual({ place: "kandy", category: "vans", sort: "newest" });
    expect(inPlace(sorted, null)).toEqual({ category: "cars", fuel: "hybrid", sort: "newest" });
  });

  it("moves between pages, and changes the words keeping the rest (K-3-10)", () => {
    const address = { q: "toyotya", place: "kandy", category: "cars", fuel: "hybrid", sort: "newest", page: "3" };

    expect(searchHref("en", withPage(address, 4))).toBe("/en/ads/kandy/cars?fuel=hybrid&page=4&q=toyotya&sort=newest");
    expect(withPage(address, 1)).not.toHaveProperty("page");
    expect(withWords(address, "toyota")).toEqual({ q: "toyota", place: "kandy", category: "cars", fuel: "hybrid", sort: "newest" });
    expect(withWords(address, "")).toEqual({ place: "kandy", category: "cars", fuel: "hybrid", sort: "newest" });
  });

  it("counts the chosen filters", () => {
    expect(chosenCount(filters)).toBe(3);
  });
});
