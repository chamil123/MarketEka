import { describe, expect, it } from "vitest";
import { robotsRules } from "./robots";
import { adUrls, escapeXml, indexXml, landingPath, pageUrls, sellerUrls, urlsetXml } from "./sitemap";

const site = "https://marketeka.com";

describe("the sitemaps (K-3-16)", () => {
  it("writes a results page's own address", () => {
    expect(landingPath({ place: "kandy", category: null, item: [] })).toBe("/ads/kandy");
    expect(landingPath({ place: null, category: "cars", item: [] })).toBe("/ads/sri-lanka/cars");
    expect(landingPath({ place: "kandy", category: "cars", item: [] })).toBe("/ads/kandy/cars");
    expect(landingPath({ place: null, category: "cars", item: ["toyota", "toyota_axio"] })).toBe("/ads/sri-lanka/cars/toyota/toyota_axio");
    expect(landingPath({ place: null, category: null, item: [] })).toBeNull();
  });

  it("lists the static pages, then the results pages with enough ads to be indexed, once each", () => {
    const urls = pageUrls([
      { place: null, category: "cars", item: [], count: 86 },
      { place: "kandy", category: "cars", item: [], count: 4 },
      { place: null, category: "cars", item: ["toyota", "toyota_axio"], count: 5 },
      { place: null, category: "cars", item: [], count: 86 },
    ]).map((url) => url.path);

    expect(urls).toEqual(["", "/ads", "/help", "/about", "/rules", "/pricing", "/safety", "/terms", "/privacy", "/ads/sri-lanka/cars", "/ads/sri-lanka/cars/toyota/toyota_axio"]);
  });

  it("lists every address in the three languages, each with the others and x-default, its date and its photo", () => {
    const xml = urlsetXml(adUrls([{ id: "01JD6S1E7Y0000000000000001", slug: "toyota-axio", lastmod: "2026-11-30T04:00:00Z", image: "https://api.marketeka.com/api/v1/media/ads/P1/full?a=1&b=2" }]), site);

    for (const lang of ["en", "si", "ta"]) {
      expect(xml).toContain(`<url><loc>https://marketeka.com/${lang}/ad/toyota-axio-01JD6S1E7Y0000000000000001</loc>`);
    }
    expect(xml.match(/<url>/g)).toHaveLength(3);
    expect(xml).toContain('<xhtml:link rel="alternate" hreflang="si-LK" href="https://marketeka.com/si/ad/toyota-axio-01JD6S1E7Y0000000000000001"/>');
    expect(xml).toContain('<xhtml:link rel="alternate" hreflang="x-default" href="https://marketeka.com/ad/toyota-axio-01JD6S1E7Y0000000000000001"/>');
    expect(xml).toContain("<lastmod>2026-11-30T04:00:00Z</lastmod>");
    // Escaped, as XML requires.
    expect(xml).toContain("<image:image><image:loc>https://api.marketeka.com/api/v1/media/ads/P1/full?a=1&amp;b=2</image:loc></image:image>");
    expect(xml.startsWith('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml"')).toBe(true);
  });

  it("lists sellers' profiles in every language, dated (K-2-13)", () => {
    const xml = urlsetXml(sellerUrls([{ id: "01M8FZX2RVG0TVW4JPENH73C27", lastmod: "2026-12-09T04:00:00Z" }]), site);
    expect(xml).toContain("<loc>https://marketeka.com/si/seller/01M8FZX2RVG0TVW4JPENH73C27</loc>");
    expect(xml.match(/<url>/g)).toHaveLength(3);
    expect(xml).toContain("<lastmod>2026-12-09T04:00:00Z</lastmod>");
  });

  it("writes the home page's x-default as the bare site", () => {
    expect(urlsetXml([{ path: "" }], site)).toContain('hreflang="x-default" href="https://marketeka.com/"');
  });

  it("indexes the sitemaps, dated", () => {
    expect(indexXml([{ loc: `${site}/sitemaps/pages.xml` }, { loc: `${site}/sitemaps/ads-0.xml`, lastmod: "2026-11-30T04:00:00Z" }])).toBe(
      '<?xml version="1.0" encoding="UTF-8"?>\n<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' +
        "<sitemap><loc>https://marketeka.com/sitemaps/pages.xml</loc></sitemap>\n" +
        "<sitemap><loc>https://marketeka.com/sitemaps/ads-0.xml</loc><lastmod>2026-11-30T04:00:00Z</lastmod></sitemap>\n</sitemapindex>\n",
    );
    expect(escapeXml(`<a href="x">'&'</a>`)).toBe("&lt;a href=&quot;x&quot;&gt;&apos;&amp;&apos;&lt;/a&gt;");
  });
});

describe("robots.txt (K-3-16)", () => {
  it("keeps crawlers out of the member's pages and searches with a query, and names the sitemap", () => {
    const robots = robotsRules(site);
    const rules = Array.isArray(robots.rules) ? robots.rules[0] : robots.rules;

    expect(rules.disallow).toEqual(expect.arrayContaining(["/en/account", "/si/messages", "/ta/post", "/en/sign-in", "/*/ads?", "/*/ads/*?"]));
    expect(rules.allow).toBe("/");
    expect(robots.sitemap).toBe("https://marketeka.com/sitemap.xml");
  });
});
