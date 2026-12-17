import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import type { Ad } from "@/lib/api/ads";
import { COMPARE_MAX, compareIds, compareList, comparePath, saveCompare, toggleCompare } from "@/lib/member/compare";
import { CompareButton } from "./CompareButton";
import { CompareTable, compareRows } from "./CompareTable";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn(), replace: vi.fn() }) }));

const A = "01M8FZX2RVG0TVW4JPENH73C27";
const B = "01M8FZX2RVG0TVW4JPENH73C28";
const C = "01M8FZX2RVG0TVW4JPENH73C29";
const D = "01M8FZX2RVG0TVW4JPENH73C2A";

const axio: Ad = {
  id: A,
  slug: "toyota-axio-2017",
  status: "live",
  available: true,
  title: "Toyota Axio 2017",
  description: "One owner.",
  text_lang: "en",
  ad_type: "sell",
  category: { slug: "cars", path: ["Vehicles", "Cars"], trail: [{ slug: "vehicles", name: "Vehicles" }, { slug: "cars", name: "Cars" }] },
  condition: "used",
  price: { amount_minor: 485_000_000, currency: "LKR", period: null },
  negotiable: true,
  urgent: false,
  reserved: false,
  place: { city: "Angulana", district: "Colombo" },
  facts: [
    { field: "Brand", label: "Toyota", key: true },
    { field: "Year", label: "2017", key: true },
    { field: "Mileage", label: "85,000 km", key: false },
  ],
  photos: [{ full: "https://api.test/p1/full", screen: null, medium: null, thumb: "https://api.test/p1/thumb", width: 2048, height: 1536, screen_width: null, medium_width: null, thumb_width: 480 }],
  seller: { id: "01M8SELLER0000000000000000", name: "Chathura P.", kind: "private", verified_business: null, shop: null, member_since: "2026-03-01T00:00:00Z", phone_verified: true, id_checked: false, live_ads: 2, response: null, rating: null },
  contact: { chat: true, phone: true, whatsapp: false },
  safety: null,
  published_at: "2026-11-28T04:00:00Z",
  expires_at: "2027-01-27T04:00:00Z",
  sold_at: null,
  map: null,
};
const fit: Ad = {
  ...axio,
  id: B,
  slug: "honda-fit-2014",
  title: "Honda Fit 2014",
  price: null,
  place: null,
  available: false,
  photos: [],
  seller: { ...axio.seller, kind: "trader" },
  facts: [
    { field: "Brand", label: "Honda", key: true },
    { field: "Year", label: "2014", key: true },
    { field: "Fuel", label: "Hybrid", key: false },
  ],
};

function memory(start?: string): Pick<Storage, "getItem" | "setItem"> & { value: string | null } {
  return {
    value: start ?? null,
    getItem() {
      return this.value;
    },
    setItem(_key: string, value: string) {
      this.value = value;
    },
  };
}

describe("the list of ads to compare (K-5-15, BUY-02)", () => {
  it("adds up to 3 ads of one category, takes one off, and starts again for another category", () => {
    let list = toggleCompare([], { id: A, category: "cars" });
    expect(list.change).toBe("added");
    list = toggleCompare(list.list, { id: B, category: "cars" });
    list = toggleCompare(list.list, { id: C, category: "cars" });
    expect(list.list.map((item) => item.id)).toEqual([A, B, C]);

    const full = toggleCompare(list.list, { id: D, category: "cars" });
    expect(full.change).toBe("full");
    expect(full.list).toHaveLength(COMPARE_MAX);

    const removed = toggleCompare(list.list, { id: B, category: "cars" });
    expect(removed).toEqual({ change: "removed", list: [{ id: A, category: "cars" }, { id: C, category: "cars" }] });

    expect(toggleCompare(list.list, { id: D, category: "vans" })).toEqual({ change: "restarted", list: [{ id: D, category: "vans" }] });
  });

  it("keeps the list on the device, and reads nothing it does not understand", () => {
    const storage = memory();
    expect(compareList(storage)).toEqual([]);
    expect(saveCompare(storage, [{ id: A, category: "cars" }, { id: B, category: "cars" }])).toBe(true);
    expect(compareList(storage).map((item) => item.id)).toEqual([A, B]);

    expect(compareList(memory("not json"))).toEqual([]);
    expect(compareList(memory(JSON.stringify({ id: A })))).toEqual([]);
    const mixed = JSON.stringify([{ id: A, category: "cars" }, { id: "x", category: "cars" }, { id: A, category: "cars" }, { id: B, category: "vans" }, null, { id: C, category: "cars" }]);
    expect(compareList(memory(mixed)).map((item) => item.id)).toEqual([A, C]);
    expect(compareList(undefined)).toEqual([]);
    expect(saveCompare(undefined, [])).toBe(false);
  });

  it("reads the ads from the page's address: real ids only, each once, at most 3", () => {
    expect(compareIds(`${A},${B}`)).toEqual([A, B]);
    expect(compareIds(`${A},${A},bad,<script>,${B},${C},${D}`)).toEqual([A, B, C]);
    expect(compareIds(undefined)).toEqual([]);
    expect(compareIds([A, B])).toEqual([A, B]);
    expect(comparePath("si", [A, B])).toBe(`/si/compare?ids=${A},${B}`);
    expect(comparePath("ta", [])).toBe("/ta/compare");
  });
});

describe("the comparison (K-5-15)", () => {
  it("has a row for every field any of the ads gives, in the form's order", () => {
    expect(compareRows([axio, fit])).toEqual(["Brand", "Year", "Mileage", "Fuel"]);
    expect(compareRows([])).toEqual([]);
  });

  it("puts the ads side by side, and says in words when one does not give a value", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const c = t.compare;
      const html = renderToStaticMarkup(<CompareTable ads={[axio, fit]} locale={locale} t={t} />);
      expect(html).toContain(`href="/${locale}/ad/toyota-axio-2017-${A}"`);
      expect(html).toContain(`href="/${locale}/ad/honda-fit-2014-${B}"`);
      expect(html).toContain("4,850,000");
      expect(html).toContain("85,000 km");
      expect(html).toContain("Hybrid");
      expect(html).toContain(t.ad.trader);
      expect(html).toContain(c.gone);
      // The Fit gives no price, place or mileage; the Axio no fuel.
      expect(html.match(new RegExp(c.noValue, "g"))).toHaveLength(4);
      expect(html).toContain(`<caption class="sr-only">${c.tableLabel}</caption>`);
      expect(html.match(/<th scope="row"/g)).toHaveLength(7);
      expect(html).toContain(`aria-label="${c.removeAd.replace("{title}", "Honda Fit 2014")}"`);
      expect(audit(html)).toEqual([]);
    }
  });

  it("offers Compare on an ad as a toggle a thumb can reach", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const html = renderToStaticMarkup(<CompareButton id={A} category="cars" locale={locale} t={t.compare} />);
      expect(html).toContain(t.compare.add);
      expect(html).toContain('aria-pressed="false"');
      expect(html).toContain("min-h-11");
      // The link to the comparison shows only once two ads are chosen, which the device knows.
      expect(html).not.toContain("/compare");
    }
  });
});
