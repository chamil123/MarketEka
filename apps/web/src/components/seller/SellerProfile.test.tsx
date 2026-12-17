import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { SearchAdCard } from "@/lib/api/search";
import { pageOf, type SellerProfile as Seller } from "@/lib/api/sellers";
import { SellerProfile } from "./SellerProfile";

// The heart on each card asks the router (K-4-11).
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/si" }));

vi.mock("next/cache", () => ({ cacheLife: vi.fn() }));

const id = "01M8SELLER0000000000000000";
const card: SearchAdCard = {
  id: "01M8FZX2RVG0TVW4JPENH73C27", slug: "toyota-axio-2017", title: "Toyota Axio 2017", text_lang: "en", ad_type: "sell",
  price: { amount_minor: 485_000_000, currency: "LKR", period: null }, place: { city: "Nugegoda", district: "Colombo" }, facts: ["2017"],
  photo: null, photo_count: 0, seller_kind: "private", seller_phone_verified: true, seller_verified_business: false, urgent: false, reserved: false, published_at: "2026-12-01T04:00:00Z",
};
const seller: Seller = {
  id, name: "Chathura P.", kind: "private", verified_business: null, shop: null, phone_verified: true, id_checked: false, member_since: "2026-03-01T00:00:00Z", live_ads: 30,
  response: null, rating: null, indexable: true, page: 1, per_page: 24, last_page: 2, ads: [card],
};
const t = getDictionary("si");
const render = (value: Seller) => renderToStaticMarkup(<SellerProfile seller={value} locale="si" t={t} now={new Date("2026-12-06T06:00:00Z")} />);

describe("a seller's profile (K-2-13)", () => {
  it("shows who they are, their trust facts, a way to report them, and their live ads", () => {
    const markup = render(seller);

    expect(markup).toContain('<h1 class="text-2xl font-bold">Chathura P.</h1>');
    expect(markup).toContain(t.ad.private);
    expect(markup).toContain(t.ad.phoneVerified);
    expect(markup).toContain("සජීවී දැන්වීම්: 30");
    expect(markup).toContain(`href="/si/seller/${id}/report"`);
    expect(markup).toContain(`href="/si/ad/toyota-axio-2017-${card.id}"`);
    expect(markup.indexOf(t.seller.report)).toBeLessThan(markup.indexOf("Toyota Axio 2017"));
  });

  it("pages through their ads with links, the first page at the profile's own address", () => {
    expect(render(seller)).toContain(`href="/si/seller/${id}?page=2"`);
    const second = render({ ...seller, page: 2 });
    expect(second).toMatch(new RegExp(`<a rel="prev"[^>]*href="/si/seller/${id}">`));
    expect(second).not.toContain('rel="next"');
    expect(render({ ...seller, last_page: 1 })).not.toContain(`aria-label="${t.search.pages}"`);
  });

  it("says when a seller has no ads on the site, and names one who gave no name", () => {
    const markup = render({ ...seller, name: null, kind: "trader", live_ads: 0, ads: [], last_page: 1 });
    expect(markup).toContain(t.seller.noAds);
    expect(markup).toContain(t.ad.unnamed);
    expect(markup).toContain(t.ad.trader);
  });

  it("links a team member to the shop of the business they sell for (K-5-02)", () => {
    const owner = "01M8OWNER00000000000000000";
    const member = { ...seller, kind: "trader" as const, verified_business: "Lanka Motors", shop: owner };
    const shops = (value: Seller) => renderToStaticMarkup(<SellerProfile seller={value} locale="si" t={t} now={new Date("2026-12-06T06:00:00Z")} shops />);

    expect(shops(member)).toContain(`href="/si/shop/${owner}"`);
    expect(shops(member)).not.toContain(`href="/si/shop/${id}"`);
    expect(shops(member)).toContain("<h1 class=\"text-2xl font-bold\">Lanka Motors</h1>");
    // No shop to link to: no link, even with the badge.
    expect(shops({ ...member, shop: null })).not.toContain("/si/shop/");
    expect(render(member)).not.toContain("/si/shop/");
  });

  it("reads the page from the address, 1 for anything else", () => {
    expect(pageOf("3")).toBe(3);
    expect(pageOf(undefined)).toBe(1);
    expect(pageOf("0")).toBe(1);
    expect(pageOf("-2")).toBe(1);
    expect(pageOf(["2", "3"])).toBe(1);
    expect(pageOf("2abc")).toBe(1);
  });
});
