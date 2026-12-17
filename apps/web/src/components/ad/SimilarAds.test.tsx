import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { SearchAdCard } from "@/lib/api/search";
import { SimilarList } from "./SimilarAds";

// The heart on each card asks the router (K-4-11).
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/si" }));

const card = (id: string, title: string): SearchAdCard => ({
  id, slug: "toyota-axio", title, text_lang: "en", ad_type: "sell", price: { amount_minor: 900_000_000, currency: "LKR", period: null },
  place: { city: "Kandy", district: "Kandy" }, facts: ["2016"], photo: null, photo_count: 0, seller_kind: "private", seller_phone_verified: true, seller_verified_business: false, urgent: false, reserved: false, published_at: "2026-11-30T04:00:00Z",
});

describe("similar ads under an ad (K-3-12)", () => {
  it("lists them as cards under a heading in the page's language", () => {
    const t = getDictionary("ta");
    const markup = renderToStaticMarkup(
      <SimilarList ads={[card("01JD6S1E7Y0000000000000001", "Axio in Kandy"), card("01JD6S1E7Y0000000000000002", "Axio in Colombo")]} locale="ta" t={t} now={new Date("2026-11-30T06:00:00Z")} />,
    );

    expect(markup).toMatch(new RegExp(`<h2 id="similar-ads"[^>]*>${t.ad.similar}</h2>`));
    expect(markup).toContain('href="/ta/ad/toyota-axio-01JD6S1E7Y0000000000000001"');
    expect(markup.indexOf("Axio in Kandy")).toBeLessThan(markup.indexOf("Axio in Colombo"));
  });

  it("shows nothing when there are none", () => {
    expect(renderToStaticMarkup(<SimilarList ads={[]} locale="en" t={getDictionary("en")} now={new Date()} />)).toBe("");
  });
});
