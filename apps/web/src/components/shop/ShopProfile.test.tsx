import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import type { SellerProfile as Seller } from "@/lib/api/sellers";
import type { Shop } from "@/lib/api/shops";
import { ShopProfile } from "./ShopProfile";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/si" }));
vi.mock("next/cache", () => ({ cacheLife: vi.fn() }));

const id = "01M8SELLER0000000000000000";
const shop: Shop = {
  id,
  name: "Lanka Motors",
  type: "company",
  type_label: "Company",
  city: { id: 1, name: "Colombo" },
  verified_at: "2026-12-01T04:00:00Z",
  about: "Reconditioned cars since 1998.\nAll vehicles inspected.",
  about_lang: "en",
  logo: { full: "http://api.test/api/v1/shops/x/logo/full?v=1", thumb: "http://api.test/api/v1/shops/x/logo/thumb?v=1" },
  hours: { mon: { opens: "08:30", closes: "17:30" }, tue: { opens: "08:30", closes: "17:30" }, wed: null, thu: null, fri: null, sat: null, sun: null },
  branches: [{ name: "Head office", city: { slug: "angulana", name: "Angulana" }, district: { slug: "colombo", name: "Colombo" }, address: "12 Galle Road" }],
  whatsapp: true,
  rating: null,
};
const seller: Seller = {
  id, name: "Chathura P.", kind: "trader", verified_business: "Lanka Motors", shop: id, phone_verified: true, id_checked: false, member_since: "2026-03-01T00:00:00Z", live_ads: 0,
  response: null, rating: null, indexable: true, page: 1, per_page: 24, last_page: 1, ads: [],
};
const render = (locale: (typeof LOCALES)[number], value: Shop, profile: Seller | null = seller) =>
  renderToStaticMarkup(<ShopProfile shop={value} seller={profile} locale={locale} t={getDictionary(locale)} now={new Date("2026-12-07T06:00:00Z")} />);

describe("a shop page (K-5-03)", () => {
  it("shows the logo, name, trust facts, WhatsApp button, about, hours and branches, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const markup = render(locale, shop);

      expect(markup).toContain("Lanka Motors</h1>");
      expect(markup).toContain('src="http://api.test/api/v1/shops/x/logo/thumb?v=1"');
      expect(markup).toContain(t.ad.verifiedBusiness);
      expect(markup).toContain(t.shop.whatsapp);
      expect(markup).toContain('<p lang="en" class="whitespace-pre-line');
      expect(markup).toContain(t.shop.days.mon);
      expect(markup).toContain(t.shop.closed);
      expect(markup).toContain("12 Galle Road");
      expect(markup).toContain("Angulana, Colombo");
      expect(markup).toContain(`href="/${locale}/seller/${id}/report"`);
      expect(audit(markup)).toEqual([]);
    }
  });

  it("never puts the WhatsApp number in the page, and leaves out what the owner did not give", () => {
    const markup = render("en", { ...shop, about: null, hours: null, branches: [], logo: null, whatsapp: false });
    const t = getDictionary("en");

    expect(markup).not.toContain("wa.me");
    expect(markup).not.toContain(t.shop.whatsapp);
    expect(markup).not.toContain(t.shop.hours);
    expect(markup).not.toContain(t.shop.branches);
    expect(markup).not.toContain("<img");
    expect(audit(markup)).toEqual([]);
  });

  it("still shows the shop, with its badge, when the seller's profile did not answer", () => {
    const t = getDictionary("si");
    const markup = render("si", shop, null);

    expect(markup).toContain(t.ad.verifiedBusiness);
    expect(markup).not.toContain(t.seller.ads);
  });
});
