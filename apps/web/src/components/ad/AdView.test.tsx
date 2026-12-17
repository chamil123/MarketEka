import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { Ad } from "@/lib/api/ads";
import { AdView } from "./AdView";
import { daysLeft } from "@/lib/ads/days";
import { audit } from "@/lib/a11y/audit";
import { fill } from "@/i18n/fill";
import { zoomFor } from "./AdMap";

// Rendered outside the app: a stand-in for Next.js's router (the Chat button goes to the conversation).
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/si" }));

const ad: Ad = {
  id: "01M8FZX2RVG0TVW4JPENH73C27",
  slug: "toyota-axio-2017",
  status: "live",
  available: true,
  title: "Toyota Axio 2017",
  description: "හොඳ තත්ත්වයේ.\nඑක් අයිතිකරුවෙක්.",
  text_lang: "si",
  ad_type: "sell",
  category: { slug: "cars", path: ["වාහන", "කාර්"], trail: [{ slug: "vehicles", name: "වාහන" }, { slug: "cars", name: "කාර්" }] },
  condition: "used",
  price: { amount_minor: 485_000_000, currency: "LKR", period: null },
  negotiable: true,
  urgent: false,
  reserved: false,
  place: { city: "අඟුලාන", district: "කොළඹ" },
  facts: [
    { field: "වෙළඳ නාමය", label: "Toyota", key: false },
    { field: "නිෂ්පාදිත වර්ෂය", label: "2017", key: true },
  ],
  photos: [
    { full: "https://api.test/p1/full", screen: "https://api.test/p1/screen", medium: "https://api.test/p1/medium", thumb: "https://api.test/p1/thumb", width: 2048, height: 1536, screen_width: 1280, medium_width: 800, thumb_width: 480 },
    // Processed before the screen and medium sizes existed (K-3-19): the master stands in for them.
    { full: "https://api.test/p2/full", screen: null, medium: null, thumb: "https://api.test/p2/thumb", width: 800, height: 600, screen_width: null, medium_width: null, thumb_width: 480 },
  ],
  seller: { id: "01M8SELLER0000000000000000", name: "Chathura P.", kind: "private", verified_business: null, shop: null, member_since: "2026-03-01T00:00:00Z", phone_verified: true, id_checked: false, live_ads: 2, response: null, rating: null },
  contact: { chat: true, phone: true, whatsapp: false },
  safety: { key: "vehicle", title: "වාහනයක් මිලදී ගැනීම", short: "ගෙවීමට පෙර වාහනය බලන්න.", checklist: ["ලියාපදිංචි පොත බලන්න."] },
  published_at: "2026-11-28T04:00:00Z",
  expires_at: "2027-01-27T04:00:00Z",
  sold_at: null,
  map: null,
};

const render = (value: Ad, shareUrl?: string) =>
  renderToStaticMarkup(<AdView ad={value} locale="si" t={getDictionary("si")} now={new Date("2026-11-28T06:00:00Z")} shareUrl={shareUrl} />);

describe("the ad page (K-2-12)", () => {
  it("labels an Urgent ad in amber beside its price, and nothing else when it is not (K-6-06, BR8)", () => {
    const t = getDictionary("si");
    expect(render({ ...ad, urgent: true })).toContain(`>${t.ad.urgent}</span>`);
    expect(render({ ...ad, urgent: false })).not.toContain(`>${t.ad.urgent}</span>`);
    // Reserved for a buyer (K-5-07): a plain label, and a buyer may still ask.
    expect(render({ ...ad, reserved: true })).toContain(`>${t.ad.reserved}</span>`);
    expect(render({ ...ad, reserved: true })).toContain(t.ad.reservedNote);
    expect(render(ad)).not.toContain(t.ad.reservedNote);
  });

  it("shows where the ad sits as links, the same trail as its structured data (K-3-15)", () => {
    const markup = render(ad);
    const t = getDictionary("si");

    expect(markup).toContain(`aria-label="${t.common.breadcrumb}"`);
    expect(markup).toContain('href="/si/ads/sri-lanka/vehicles"');
    expect(markup).toContain('href="/si/ads/sri-lanka/cars"');
    expect(markup).toContain(`<span aria-current="page" class="max-w-[16rem] truncate">${ad.title}</span>`);
  });

  it("shows the ad as 09 §5.4 draws it, in the page's language", () => {
    const markup = render(ad);

    expect(markup).toContain("<h1");
    expect(markup).toContain("Toyota Axio 2017");
    expect(markup).toContain("4,850,000");
    expect(markup).toContain("සාකච්ඡා කළ හැක");
    expect(markup).toContain("අඟුලාන, කොළඹ");
    expect(markup).toContain("පළ කළා");
    // Key facts first, then every detail.
    expect(markup.indexOf("ප්‍රධාන කරුණු")).toBeLessThan(markup.indexOf("සියලු විස්තර"));
    expect(markup).toContain("<dt");
    // The seller's text keeps its own language.
    expect(markup).toContain('lang="si"');
    expect(markup).toContain("Chathura P.");
    expect(markup).toContain("දුරකථනය තහවුරුයි");
    expect(markup).toContain("ගෙවීමට පෙර වාහනය බලන්න.");
    expect(markup).toContain("ලියාපදිංචි පොත බලන්න.");
    // The cover loads first, the next photo later, each named. A phone picks the medium or the
    // screen size, never the 2048 px master, which is over the page's image budget (K-3-19).
    expect(markup).toMatch(/src="https:\/\/api.test\/p1\/screen"[^>]*srcSet="https:\/\/api.test\/p1\/thumb 480w, https:\/\/api.test\/p1\/medium 800w, https:\/\/api.test\/p1\/screen 1280w"[^>]*sizes="\(min-width: 48rem\) 48rem, 100vw"[^>]*loading="eager"/);
    expect(markup).toMatch(/src="https:\/\/api.test\/p2\/full"[^>]*srcSet="https:\/\/api.test\/p2\/thumb 480w, https:\/\/api.test\/p2\/full 800w"[^>]*loading="lazy"/);
    expect(markup).toContain("ඡායාරූපය 2 න් 1");
  });

  it("says what a rent's price is for, next to the price (K-2-10)", () => {
    const markup = render({ ...ad, ad_type: "rent", price: { amount_minor: 5_000_000, currency: "LKR", period: "month" } });

    expect(markup).toMatch(/රු\. 50,000<span[^>]*>මාසයකට<\/span>/);
  });

  it("offers only what the seller offers: Call shows the number on a tap, Chat opens a message box (K-4-01)", () => {
    const markup = render(ad);

    expect(markup).toMatch(/<button type="button"[^>]*>.*චැට්<\/button>/);
    expect(markup).not.toMatch(/<button[^>]*disabled[^>]*>.*චැට්/);
    expect(markup).toMatch(/<button type="button"[^>]*>.*අමතන්න<\/button>/);
    expect(markup).not.toContain("WhatsApp හරහා");
    // The box opens on a tap: not in the page before.
    expect(markup).not.toContain('id="chat-start"');
    // The number is not in the page until it is asked for.
    expect(markup).not.toContain("tel:");
  });

  it("says a sold ad is no longer available, with no way to contact", () => {
    const markup = render({ ...ad, status: "sold", available: false });

    expect(markup).toContain("මෙම භාණ්ඩය විකුණා ඇත.");
    expect(markup).not.toContain("අමතන්න");
    expect(markup).not.toContain("/report");
  });

  it("links its safety advice to the safety centre's page for its kind (K-4-10)", () => {
    expect(render(ad)).toMatch(new RegExp(`<a[^>]*href="/si/safety/vehicle"[^>]*>${getDictionary("si").safety.more}</a>`));
  });

  it("links to the seller's profile (K-2-13)", () => {
    const markup = render(ad);
    expect(markup).toMatch(new RegExp(`<a[^>]*href="/si/seller/${ad.seller.id}"[^>]*>${getDictionary("si").ad.viewProfile}`));
  });

  it("links to its report page, the same for everyone (K-4-08)", () => {
    const markup = render(ad);
    const t = getDictionary("si");

    expect(markup).toMatch(new RegExp(`<a[^>]*href="/si/ad/toyota-axio-2017-${ad.id}/report"[^>]*>.*${t.ad.report}</a>`));
    // Before the seller's contact buttons, which sit in the bar at the bottom.
    expect(markup.indexOf(t.ad.report)).toBeLessThan(markup.indexOf("අමතන්න"));
  });

  it("passes the accessibility audit, available or sold (K-4-26)", () => {
    expect(audit(render(ad))).toEqual([]);
    expect(audit(render({ ...ad, status: "sold", available: false }))).toEqual([]);
  });

  it("loads only the cover photo when data saver is on, the others on a tap (K-4-23)", () => {
    const markup = render(ad);

    expect(markup).toContain('data-saver-gallery=""');
    // The second photo waits; the cover never does.
    expect(markup.match(/<li[^>]*data-saver-defer=""/g)).toHaveLength(1);
    expect(markup).toContain("ඡායාරූප 2ම පෙන්වන්න");
    expect(render({ ...ad, photos: ad.photos.slice(0, 1) })).not.toContain("data-saver-only");
  });

  it("shows the area of a property's map pin, with directions, drawn with no script (D28)", () => {
    const t = getDictionary("si");
    // The page reads the map from the API, never from the category (fields are data).
    const markup = render({ ...ad, map: { lat: 6.935, lng: 79.845, radius_m: 500 } });

    expect(markup).toContain(`>${t.ad.location}</h2>`);
    // The area round the point the API rounded: a circle over map squares that load when seen.
    expect(markup).toMatch(/<img[^>]*src="https:\/\/tile\.openstreetmap\.org\/15\/\d+\/\d+\.png"[^>]*loading="lazy"/);
    expect(markup).toContain("<circle");
    expect(markup).toContain(fill(t.ad.mapApprox, { m: "500" }));
    expect(markup).toContain('href="https://www.google.com/maps/search/?api=1&amp;query=6.935,79.845"');
    expect(markup).toContain(t.ad.mapCredit);
    // With data saver on, the map waits for a tap.
    expect(markup).toMatch(/<button[^>]*data-saver-only=""[^>]*data-saver-show=""[^>]*>.*සිතියම පෙන්වන්න<\/button>/);
    expect(audit(markup)).toEqual([]);

    // Without a pin, nothing of it.
    expect(render(ad)).not.toContain("tile.openstreetmap.org");
    expect(render(ad)).not.toContain("google.com/maps");
  });

  it("offers Share on an available ad, with its own address and nothing else in it (D28)", () => {
    const t = getDictionary("si");
    const url = `https://marketeka.com/si/ad/toyota-axio-2017-${ad.id}`;
    const markup = render(ad, url);

    expect(markup).toMatch(new RegExp(`<button[^>]*aria-expanded="false"[^>]*>.*${t.ad.share}</span></button>`));
    expect(markup).toContain(`https://wa.me/?text=${encodeURIComponent(`${ad.title}\n${url}`)}`);
    expect(markup).toContain(`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`);
    expect(audit(markup)).toEqual([]);
    // Not on a sold ad, nor without an address.
    expect(render({ ...ad, status: "sold", available: false }, url)).not.toContain(t.ad.share);
    expect(render(ad)).not.toContain("wa.me");
  });

  it("comes as close on the map as the circle allows (D28)", () => {
    // 500 m near Colombo: about 105 px at zoom 15, too large at 16.
    expect(zoomFor(500, 6.935)).toBe(15);
    expect(zoomFor(2000, 6.935)).toBe(13);
    expect(zoomFor(1_000_000, 6.935)).toBe(6);
  });

  it("counts the days an ad has left", () => {
    expect(daysLeft("2027-01-27T04:00:00Z", new Date("2026-11-28T04:00:00Z"))).toBe(60);
    expect(daysLeft("2026-11-27T04:00:00Z", new Date("2026-11-28T04:00:00Z"))).toBe(0);
  });
});
