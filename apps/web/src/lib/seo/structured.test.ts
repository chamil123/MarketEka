import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { SearchData } from "@/lib/api/search";
import { PATH_FIELDS } from "@/lib/search/address";
import { breadcrumbJsonLd, searchCrumbs } from "./crumbs";
import { itemListJsonLd, siteJsonLd } from "./structured";
import { structuredDataProblems } from "./validate";

const site = "https://marketeka.com";
const data: Pick<SearchData, "category" | "place" | "filters"> = {
  category: { slug: "cars", name: "කාර්", path: ["වාහන", "කාර්"], trail: [{ slug: "vehicles", name: "වාහන" }, { slug: "cars", name: "කාර්" }] },
  place: { slug: "kandy", name: "මහනුවර", level: "district", path: [{ slug: "central-province", name: "මධ්‍යම" }] },
  filters: [
    { key: "vehicle_brand", label: "brand", kind: "options", multiple: true, depends_on: null, count: null, selected: true, units: [], unit: null, min: null, max: null, options: [{ value: "toyota", label: "Toyota", count: 3, selected: true }] },
    { key: "vehicle_model", label: "model", kind: "options", multiple: true, depends_on: "vehicle_brand", count: null, selected: true, units: [], unit: null, min: null, max: null, options: [{ value: "toyota_axio", label: "Axio", count: 1, selected: true }] },
  ],
};
const address = { place: "kandy", category: "cars", vehicle_brand: "toyota", vehicle_model: "toyota_axio", fuel: "hybrid", [PATH_FIELDS]: "vehicle_brand,vehicle_model" };

describe("a results page's structured data (K-3-15)", () => {
  it("trails from home through the category, the place, the brand and the model, as the page shows", () => {
    const crumbs = searchCrumbs(getDictionary("si"), "si", data, address);

    expect(crumbs.map((c) => c.name)).toEqual([getDictionary("si").nav.home, "වාහන", "කාර්", "මහනුවර", "Toyota", "Axio"]);
    expect(crumbs.map((c) => c.href)).toEqual([
      "/si",
      "/si/ads/sri-lanka/vehicles",
      "/si/ads/sri-lanka/cars",
      "/si/ads/kandy/cars",
      "/si/ads/kandy/cars/toyota",
      "/si/ads/kandy/cars/toyota/toyota_axio",
    ]);
    expect(structuredDataProblems([breadcrumbJsonLd(crumbs, site)])).toEqual([]);
    // The last step is the page itself: no link.
    const last = (breadcrumbJsonLd(crumbs, site).itemListElement as Record<string, unknown>[]).at(-1);
    expect(last).not.toHaveProperty("item");
  });

  it("trails to all ads when nothing is chosen", () => {
    const t = getDictionary("en");
    expect(searchCrumbs(t, "en", { category: null, place: null, filters: [] }, {})).toEqual([
      { name: t.nav.home, href: "/en" },
      { name: t.nav.search, href: "/en/ads" },
    ]);
  });

  it("lists the page's ads by their place in the whole list", () => {
    const list = itemListJsonLd(
      [
        { id: "01JD6S1E7Y0000000000000001", slug: "toyota-axio", title: "Axio one" },
        { id: "01JD6S1E7Y0000000000000002", slug: "toyota-axio", title: "Axio two" },
      ],
      "ta",
      site,
      21,
    );

    expect(list).toMatchObject({
      "@type": "ItemList",
      itemListElement: [
        { position: 21, url: "https://marketeka.com/ta/ad/toyota-axio-01JD6S1E7Y0000000000000001", name: "Axio one" },
        { position: 22, url: "https://marketeka.com/ta/ad/toyota-axio-01JD6S1E7Y0000000000000002" },
      ],
    });
    expect(structuredDataProblems([list])).toEqual([]);
  });
});

describe("the site's structured data (K-3-15)", () => {
  it("is a WebSite with its search in the page's language, and the Organization", () => {
    const [website, organisation] = siteJsonLd("Marketeka", "si", site);

    expect(website).toMatchObject({
      "@type": "WebSite",
      url: "https://marketeka.com/si",
      inLanguage: "si-LK",
      potentialAction: { target: { urlTemplate: "https://marketeka.com/si/ads?q={search_term_string}" } },
    });
    expect(organisation).toMatchObject({ "@type": "Organization", name: "Marketeka", url: "https://marketeka.com/" });
    expect(structuredDataProblems(siteJsonLd("Marketeka", "en", site))).toEqual([]);
  });
});

describe("the structured-data check", () => {
  it("finds what search engines would refuse", () => {
    expect(
      structuredDataProblems([
        { "@context": "https://schema.org", "@type": "Product", name: "", url: "/relative", offers: { "@type": "Offer", price: 1.5, priceCurrency: "rupees", availability: "in stock" } },
        { "@context": "https://schema.org", "@type": "BreadcrumbList", itemListElement: [{ "@type": "ListItem", position: 2, name: "Home", item: "/en" }, { "@type": "ListItem", position: 3, name: "Cars" }] },
        { "@context": "http://example.org", "@type": "Event" },
      ]),
    ).toEqual([
      "#1 Product: a Product needs a name",
      "#1 Product: a Product needs its absolute url",
      "#1 Product: an Offer's price must be whole rupees",
      "#1 Product: priceCurrency must be ISO 4217",
      "#1 Product: availability must be a schema.org ItemAvailability",
      "#2 BreadcrumbList: breadcrumb step 1 is out of order",
      "#2 BreadcrumbList: breadcrumb step 1 needs an absolute link",
      "#2 BreadcrumbList: breadcrumb step 2 is out of order",
      "#3 Event: @context is not https://schema.org",
      "#3 Event: @type Event is not one Marketeka writes",
    ]);
  });
});
