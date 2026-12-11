import { describe, expect, it } from "vitest";
import { moveActive, suggestionAddress, suggestionHref } from "./suggest";

const axio = { q: null, category: "cars", filters: { vehicle_brand: "toyota", vehicle_model: "toyota_axio" } };

describe("where a suggestion leads (K-3-09)", () => {
  it("opens the item's category with its filters chosen, keeping the place and the order", () => {
    const address = { q: "axi", place: "kandy", category: "vans", fuel: "diesel", sort: "newest", page: "3" };

    expect(suggestionAddress(address, axio)).toEqual({ place: "kandy", sort: "newest", category: "cars", vehicle_brand: "toyota", vehicle_model: "toyota_axio" });
    expect(suggestionHref("si", address, axio)).toBe("/si/ads/kandy/cars?sort=newest&vehicle_brand=toyota&vehicle_model=toyota_axio");
    expect(suggestionHref("en", {}, axio)).toBe("/en/ads/sri-lanka/cars?vehicle_brand=toyota&vehicle_model=toyota_axio");
  });

  it("searches a popular search's words, in the whole site", () => {
    expect(suggestionHref("ta", { category: "cars", fuel: "hybrid" }, { q: "aqua hybrid 2015", category: null, filters: {} })).toBe("/ta/ads?q=aqua+hybrid+2015");
  });
});

describe("moving through the suggestions with the keys", () => {
  it("goes down from the box to the first, past the last back to the box, and up from the box to the last", () => {
    expect(moveActive(-1, 1, 3)).toBe(0);
    expect(moveActive(0, 1, 3)).toBe(1);
    expect(moveActive(2, 1, 3)).toBe(-1);
    expect(moveActive(-1, -1, 3)).toBe(2);
    expect(moveActive(0, -1, 3)).toBe(-1);
    expect(moveActive(-1, 1, 0)).toBe(-1);
  });
});
