import { describe, expect, it } from "vitest";
import type { Ad } from "@/lib/api/ads";
import { adPath, adSubPath, parseAdSegment } from "./url";
import { getDictionary } from "@/i18n/dictionaries";
import { adCrumbs } from "@/lib/seo/crumbs";
import { structuredDataProblems } from "@/lib/seo/validate";
import { adStructuredData, scriptJson } from "./structured";

const id = "01M8FZX2RVG0TVW4JPENH73C27";

describe("an ad's address (09 §3)", () => {
  it("is /{lang}/ad/{slug}-{id}, the same in every language", () => {
    expect(adPath("si", "toyota-axio-2017", id)).toBe(`/si/ad/toyota-axio-2017-${id}`);
    expect(adSubPath("", id)).toBe(`/ad/${id}`);
  });

  it("is read back by its last 26 characters, whatever the slug", () => {
    expect(parseAdSegment(`toyota-axio-2017-${id}`)).toEqual({ slug: "toyota-axio-2017", id });
    expect(parseAdSegment(id)).toEqual({ slug: "", id });
    expect(parseAdSegment(`old-title-${id}`)?.id).toBe(id);
    expect(parseAdSegment("toyota-axio-2017")).toBeNull();
    expect(parseAdSegment(`toyota${id}`)).toBeNull();
    expect(parseAdSegment(`${id.slice(0, 25)}!`)).toBeNull();
  });
});

describe("an ad's structured data (12 §3.2, K-3-15)", () => {
  const ad = {
    id,
    slug: "toyota-axio-2017",
    status: "live",
    available: true,
    title: "Toyota Axio 2017 </script><script>alert(1)</script>",
    description: "One owner.",
    text_lang: "en",
    ad_type: "sell",
    category: { slug: "cars", path: ["Vehicles", "Cars"], trail: [{ slug: "vehicles", name: "Vehicles" }, { slug: "cars", name: "Cars" }] },
    condition: "used",
    price: { amount_minor: 485_000_000, currency: "LKR", period: null },
    negotiable: true,
    urgent: false, reserved: false,
    place: { city: "Angulana", district: "Colombo" },
    facts: [],
    photos: [{ full: "https://api.test/a/full", screen: "https://api.test/a/screen", medium: "https://api.test/a/medium", thumb: "https://api.test/a/thumb", width: 800, height: 600, screen_width: 800, medium_width: 800, thumb_width: 480 }],
    seller: { id: "s", name: null, kind: "private", verified_business: null, shop: null, member_since: null, phone_verified: true, id_checked: false, live_ads: 1, response: null, rating: null },
    contact: { chat: true, phone: true, whatsapp: false },
    safety: null,
    published_at: null,
    expires_at: null,
    sold_at: null,
    map: null,
  } as Ad;
  const site = "https://marketeka.com";
  const href = `/en/ad/toyota-axio-2017-${id}`;
  const t = getDictionary("en");
  const data = (value: Ad) => adStructuredData(value, site + href, adCrumbs(t, "en", value, href), site, value.seller.name ?? t.ad.unnamed);

  it("is a Product with its Offer in whole rupees, its condition and its seller, and the page's breadcrumb", () => {
    const [product, breadcrumb] = data(ad);

    expect(product).toMatchObject({
      "@type": "Product",
      image: ["https://api.test/a/full"],
      offers: {
        "@type": "Offer", price: 4_850_000, priceCurrency: "LKR", availability: "https://schema.org/InStock",
        itemCondition: "https://schema.org/UsedCondition", seller: { "@type": "Person", name: t.ad.unnamed },
      },
    });
    expect(breadcrumb).toMatchObject({
      "@type": "BreadcrumbList",
      itemListElement: [
        { position: 1, name: "Home", item: "https://marketeka.com/en" },
        { position: 2, name: "Vehicles", item: "https://marketeka.com/en/ads/sri-lanka/vehicles" },
        { position: 3, name: "Cars", item: "https://marketeka.com/en/ads/sri-lanka/cars" },
        { position: 4, name: ad.title },
      ],
    });
    expect(structuredDataProblems(data(ad))).toEqual([]);
  });

  it("says sold, a business seller, and leaves out what the ad does not have", () => {
    const [sold] = data({ ...ad, available: false, condition: null, seller: { ...ad.seller, name: "Lanka Motors", kind: "trader" } });
    expect(sold).toMatchObject({ offers: { availability: "https://schema.org/SoldOut", seller: { "@type": "Organization", name: "Lanka Motors" } } });
    expect((sold.offers as Record<string, unknown>).itemCondition).toBeUndefined();

    const [wanted] = data({ ...ad, price: null, photos: [] });
    expect(wanted).not.toHaveProperty("offers");
    expect(wanted).not.toHaveProperty("image");
    expect(structuredDataProblems(data({ ...ad, price: null, photos: [] }))).toEqual([]);
  });

  it("cannot be closed by the seller's text", () => {
    const json = scriptJson(data(ad));
    expect(json).not.toContain("</script>");
    expect(JSON.parse(json)[0].name).toBe(ad.title);
  });
});
