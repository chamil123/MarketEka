import { readdirSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";
import { hasSection, SECTIONS } from "./sections";

describe("the addresses pages answer (K-3-17)", () => {
  it("knows every folder of the language tree, and nothing else", () => {
    const folder = fileURLToPath(new URL("../../app/[lang]", import.meta.url));
    const folders = readdirSync(folder, { withFileTypes: true })
      .filter((entry) => entry.isDirectory() && !entry.name.startsWith("[") && !entry.name.startsWith("("))
      .map((entry) => entry.name);
    expect([...SECTIONS].sort()).toEqual(folders.sort());
  });

  it("lets the home page and every section through, and nothing else", () => {
    for (const path of ["/en", "/en/", "/si/ads/kandy/cars", "/ta/ad/toyota-axio-01JD6S1E7Y0000000000000001", "/en/help/selling", "/si/seller/01JD6S1E7Y0000000000000001", "/ta/shop/01JD6S1E7Y0000000000000001", "/en/account/orders/01JD6S1E7Y0000000000000001"]) {
      expect(hasSection(path)).toBe(true);
    }
    for (const path of ["/en/no-such-page", "/si/wp-admin/setup.php", "/ta/Ads", "/en/%E0%B6%9A"]) {
      expect(hasSection(path)).toBe(false);
    }
  });
});
