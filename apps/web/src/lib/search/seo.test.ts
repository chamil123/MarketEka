import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { SearchFilter } from "@/lib/api/search";
import { canonicalAddress, inCategory, isCanonical, PATH_FIELDS, readAddress, searchHref, searchSubPath, toggleValue, withPathFields } from "./address";
import { itemLabel, searchHeading } from "./heading";
import { canonicalSearchRedirect } from "./redirects";

const fields = ["vehicle_brand", "vehicle_model"];

function filter(key: string, options: [string, string][] = [], rest: Partial<SearchFilter> = {}): SearchFilter {
  return {
    key, label: key, kind: "options", multiple: true, depends_on: null, count: null, selected: false, units: [], unit: null, min: null, max: null,
    options: options.map(([value, label]) => ({ value, label, count: 1, selected: true })), ...rest,
  };
}

describe("a results page's item path (K-3-14)", () => {
  it("reads brand and model from the path, and names their fields once the API has", () => {
    const address = readAddress({ fuel: "hybrid" }, { place: "kandy", category: "cars", item: ["toyota", "toyota_axio"] });
    expect(address).toEqual({ fuel: "hybrid", place: "kandy", category: "cars", item: "toyota,toyota_axio" });

    const here = withPathFields(address, fields);
    expect(here).toEqual({ fuel: "hybrid", place: "kandy", category: "cars", vehicle_brand: "toyota", vehicle_model: "toyota_axio", [PATH_FIELDS]: "vehicle_brand,vehicle_model" });
    expect(searchHref("si", here)).toBe("/si/ads/kandy/cars/toyota/toyota_axio?fuel=hybrid");
  });

  it("puts a brand and model in the path only with one value each, the brand first", () => {
    const cars = { category: "cars", [PATH_FIELDS]: "vehicle_brand,vehicle_model" };

    expect(searchHref("en", { ...cars, vehicle_brand: "toyota" })).toBe("/en/ads/sri-lanka/cars/toyota");
    expect(searchHref("en", { ...cars, vehicle_brand: "toyota,honda" })).toBe("/en/ads/sri-lanka/cars?vehicle_brand=toyota,honda");
    expect(searchHref("en", { ...cars, vehicle_model: "toyota_axio" })).toBe("/en/ads/sri-lanka/cars?vehicle_model=toyota_axio");
    expect(searchHref("en", { ...cars, vehicle_brand: "toyota", vehicle_model: "toyota_axio,toyota_premio" })).toBe("/en/ads/sri-lanka/cars/toyota?vehicle_model=toyota_axio,toyota_premio");
    // The note of the fields is never in an address, nor sent anywhere.
    expect(searchHref("en", { ...cars, vehicle_brand: "toyota" })).not.toContain("path");
    // Another category learns its own fields again.
    expect(inCategory({ ...cars, vehicle_brand: "toyota" }, "vans")).toEqual({ category: "vans" });
  });

  it("moves a brand chosen in the filters into the path, and out again when a second is chosen", () => {
    const here = { place: "kandy", category: "cars", [PATH_FIELDS]: "vehicle_brand,vehicle_model" };
    const brand = filter("vehicle_brand");
    const model = filter("vehicle_model", [], { depends_on: "vehicle_brand" });

    const toyota = toggleValue(here, [brand, model], brand, "toyota");
    expect(searchHref("en", toyota)).toBe("/en/ads/kandy/cars/toyota");
    expect(searchHref("en", toggleValue(toyota, [brand, model], brand, "honda"))).toBe("/en/ads/kandy/cars?vehicle_brand=toyota,honda");
  });
});

describe("which results pages are indexed, and their canonical page (K-3-14, 12 §3.3)", () => {
  const here = { place: "kandy", category: "cars", vehicle_brand: "toyota", vehicle_model: "toyota_axio", [PATH_FIELDS]: "vehicle_brand,vehicle_model" };

  it("keeps a page that holds only its path, and points words, filters, order and page to it", () => {
    expect(isCanonical(here)).toBe(true);
    expect(isCanonical({ category: "cars" })).toBe(true);
    expect(isCanonical({})).toBe(true);
    const extras: Record<string, string>[] = [{ q: "axio" }, { fuel: "hybrid" }, { sort: "newest" }, { page: "2" }];
    for (const extra of extras) {
      const address = { ...here, ...extra };
      expect(isCanonical(address)).toBe(false);
      expect(searchSubPath(canonicalAddress(address))).toBe("/ads/kandy/cars/toyota/toyota_axio");
    }
    // Two brands are a filter: the canonical page is the category's.
    expect(searchSubPath(canonicalAddress({ ...here, vehicle_brand: "toyota,honda", vehicle_model: "" }))).toBe("/ads/kandy/cars");
    expect(searchSubPath(canonicalAddress({ q: "axio", sort: "newest" }))).toBe("/ads");
  });

  it("titles the page with its brand and model, in the page's language", () => {
    const data = { filters: [filter("vehicle_brand", [["toyota", "Toyota"]]), filter("vehicle_model", [["toyota_axio", "Axio"]])] };
    const kandy = { slug: "kandy", name: "Kandy", level: "district" as const, path: [] };
    const cars = { slug: "cars", name: "Cars", path: ["Vehicles", "Cars"], trail: [{ slug: "vehicles", name: "Vehicles" }, { slug: "cars", name: "Cars" }] };

    expect(itemLabel(data, here)).toBe("Toyota Axio");
    expect(searchHeading(getDictionary("en"), { category: cars, place: kandy }, itemLabel(data, here))).toBe("Toyota Axio in Kandy");
    expect(searchHeading(getDictionary("en"), { category: cars, place: null }, "Toyota Axio")).toBe("Toyota Axio");
    expect(searchHeading(getDictionary("si"), { category: cars, place: { ...kandy, name: "මහනුවර" } }, "Toyota Axio")).toBe("මහනුවර ප්‍රදේශයේ Toyota Axio");
  });
});

describe("the one address of a results page (K-3-14)", () => {
  it("sends a category in the query to its path, and all of Sri Lanka alone to /ads", () => {
    expect(canonicalSearchRedirect("/en/ads", "?category=cars&fuel=hybrid,petrol")).toBe("/en/ads/sri-lanka/cars?fuel=hybrid,petrol");
    expect(canonicalSearchRedirect("/si/ads/kandy", "?category=cars")).toBe("/si/ads/kandy/cars");
    expect(canonicalSearchRedirect("/ta/ads/sri-lanka", "?q=axio")).toBe("/ta/ads?q=axio");
    expect(canonicalSearchRedirect("/ta/ads/sri-lanka/", "")).toBe("/ta/ads");
  });

  it("leaves the one address, and anything it cannot be sure of, alone", () => {
    expect(canonicalSearchRedirect("/en/ads", "?q=axio")).toBeNull();
    expect(canonicalSearchRedirect("/en/ads/kandy/cars", "?category=vans")).toBeNull();
    expect(canonicalSearchRedirect("/en/ads", "?category=cars&category=vans")).toBeNull();
    expect(canonicalSearchRedirect("/en/ads", "?category=Not%20a%20slug")).toBeNull();
    expect(canonicalSearchRedirect("/en/ad/toyota-axio-01JD6S1E7Y0000000000000000", "?category=cars")).toBeNull();
  });
});
