import { describe, expect, it } from "vitest";
import { lastSearch, rememberSearch, subPath } from "./recent";

function memory(): Storage {
  const items = new Map<string, string>();
  return {
    get length() {
      return items.size;
    },
    clear: () => items.clear(),
    getItem: (key) => items.get(key) ?? null,
    key: (i) => [...items.keys()][i] ?? null,
    removeItem: (key) => void items.delete(key),
    setItem: (key, value) => void items.set(key, String(value)),
  };
}

describe("the buyer's last search, on their device (K-3-11)", () => {
  it("keeps one search per language and gives it back", () => {
    const storage = memory();
    rememberSearch(storage, "si", { path: "/ads/kandy/cars?q=axio", label: "මහනුවර ප්‍රදේශයේ කාර්: “axio”" });
    rememberSearch(storage, "en", { path: "/ads?category=cars", label: "Cars" });

    expect(lastSearch(storage, "si")).toEqual({ path: "/ads/kandy/cars?q=axio", label: "මහනුවර ප්‍රදේශයේ කාර්: “axio”" });
    expect(lastSearch(storage, "en")).toEqual({ path: "/ads?category=cars", label: "Cars" });
    expect(lastSearch(storage, "ta")).toBeNull();
  });

  it("never gives back anything but a results page's address", () => {
    const storage = memory();
    for (const path of ["//evil.example/ads", "https://evil.example", "/account", "/adsx", "javascript:alert(1)"]) {
      storage.setItem("marketeka.lastSearch.en", JSON.stringify({ path, label: "x" }));
      expect(lastSearch(storage, "en")).toBeNull();
    }
    storage.setItem("marketeka.lastSearch.en", "{not json");
    expect(lastSearch(storage, "en")).toBeNull();

    // And never keeps one.
    rememberSearch(storage, "ta", { path: "/account", label: "x" });
    expect(lastSearch(storage, "ta")).toBeNull();
  });

  it("works without storage, or with storage that refuses", () => {
    const refusing = { setItem: () => { throw new Error("full"); }, getItem: () => { throw new Error("blocked"); } };

    expect(() => rememberSearch(refusing, "en", { path: "/ads", label: "Search" })).not.toThrow();
    expect(lastSearch(refusing, "en")).toBeNull();
    expect(lastSearch(undefined, "en")).toBeNull();
  });

  it("keeps a short label, and the address without its language", () => {
    const storage = memory();
    rememberSearch(storage, "en", { path: "/ads", label: "a".repeat(500) });

    expect(lastSearch(storage, "en")?.label).toHaveLength(120);
    expect(subPath("/si/ads/kandy/cars?q=axio")).toBe("/ads/kandy/cars?q=axio");
    expect(subPath("/ta/ads")).toBe("/ads");
  });
});
