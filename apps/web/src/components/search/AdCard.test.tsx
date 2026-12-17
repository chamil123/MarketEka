import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { SearchAdCard } from "@/lib/api/search";
import { AdCard } from "./AdCard";
import { PaidRow } from "./PaidRow";
import { Hint, Pages, Relax } from "./SearchPage";

// The heart on each card asks the router (K-4-11).
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/si" }));

const now = new Date("2026-11-30T06:00:00Z");

const car: SearchAdCard = {
  id: "01JD6S1E7Y0000000000000000",
  slug: "toyota-axio-2017",
  title: "ටොයොටා ඇක්සියෝ 2017",
  text_lang: "si",
  ad_type: "sell",
  price: { amount_minor: 485_000_000, currency: "LKR", period: null },
  place: { city: "නුගේගොඩ", district: "කොළඹ" },
  facts: ["2017", "85,000 කි.මී.", "හයිබ්‍රිඩ්"],
  photo: "https://api.example/api/v1/media/ads/01JD6S1E7Y0000000000000001/thumb",
  photo_count: 8,
  seller_kind: "trader",
  seller_phone_verified: true,
  seller_verified_business: false,
  urgent: false, reserved: false,
  published_at: "2026-11-30T04:00:00Z",
};

describe("an ad card (K-3-10)", () => {
  it("labels a reserved ad plainly, never in amber, in every language (K-5-07)", () => {
    for (const locale of ["en", "si", "ta"] as const) {
      const t = getDictionary(locale);
      const markup = renderToStaticMarkup(<AdCard ad={{ ...car, reserved: true }} locale={locale} t={t} now={now} />);
      expect(markup).toContain(`>${t.ad.reserved}</span>`);
      expect(markup).not.toContain("bg-paid");
    }
    expect(renderToStaticMarkup(<AdCard ad={car} locale="en" t={getDictionary("en")} now={now} />)).not.toContain(">Reserved<");
  });

  it("labels a paid slot and an Urgent ad in amber, in every language (K-6-06, BR8)", () => {
    for (const locale of ["en", "si", "ta"] as const) {
      const t = getDictionary(locale);
      const markup = renderToStaticMarkup(<AdCard ad={{ ...car, urgent: true }} locale={locale} t={t} now={now} paid={t.ad.topAd} />);
      expect(markup).toContain(t.ad.topAd);
      expect(markup).toContain(t.ad.urgent);
      expect(markup.match(/bg-paid/g)).toHaveLength(2);
    }
    // An ordinary card has neither label.
    const t = getDictionary("en");
    const plain = renderToStaticMarkup(<AdCard ad={car} locale="en" t={t} now={now} />);
    expect(plain).not.toContain("bg-paid");
    expect(plain).not.toContain(`>${t.ad.urgent}<`);
  });

  it("puts paid placements in a row of their own, under a heading and a note, each card labelled (K-6-06)", () => {
    const t = getDictionary("si");
    const markup = renderToStaticMarkup(
      <PaidRow id="top-ads" title={t.search.topAds} note={t.ad.paidNote} label={t.ad.topAd} ads={[car, { ...car, id: "01JD6S1E7Y0000000000000009" }]} locale="si" t={t} now={now} layout="list" />,
    );
    expect(markup).toContain('aria-labelledby="top-ads"');
    expect(markup).toContain(`<h2 id="top-ads" class="text-lg font-bold">${t.search.topAds}</h2>`);
    expect(markup).toContain(t.ad.paidNote);
    expect(markup.split(`>${t.ad.topAd}<`)).toHaveLength(3);
    expect(markup.match(/<li>/g)).toHaveLength(2);

    // No paid ads, no row: never an empty heading.
    expect(renderToStaticMarkup(<PaidRow id="top-ads" title={t.search.topAds} note={t.ad.paidNote} label={t.ad.topAd} ads={[]} locale="si" t={t} now={now} />)).toBe("");
  });

  it("shows the photo and count, title, price, facts, town and age, and Trader, as one link", () => {
    const t = getDictionary("si");
    const markup = renderToStaticMarkup(<AdCard ad={car} locale="si" t={t} now={now} />);

    expect(markup).toContain(`href="/si/ad/toyota-axio-2017-${car.id}"`);
    expect(markup).toContain('<h3 class="line-clamp-2 font-semibold leading-snug" lang="si">');
    expect(markup).toContain(`src="${car.photo}"`);
    expect(markup).toContain('loading="lazy"');
    expect(markup).toContain('alt=""');
    expect(markup).toContain(t.ad.photos.replace("{count}", "8"));
    expect(markup).toContain("රු. 4,850,000");
    expect(markup).toContain("2017 · 85,000 කි.මී. · හයිබ්‍රිඩ්");
    expect(markup).toContain("නුගේගොඩ · ");
    expect(markup).toContain(t.ad.trader);
    // The seller proved a number: a fact badge, with its icon (K-4-09).
    expect(markup).toContain(t.ad.phoneVerified);
    // Only one link: the title, stretched over the card.
    expect(markup.match(/<a /g)).toHaveLength(1);
  });

  it("shows a verified business's badge instead of Trader, in every language (K-5-01)", () => {
    for (const locale of ["en", "si", "ta"] as const) {
      const t = getDictionary(locale);
      const markup = renderToStaticMarkup(<AdCard ad={{ ...car, seller_verified_business: true }} locale={locale} t={t} now={now} />);
      expect(markup).toContain(t.ad.verifiedBusiness);
      expect(markup).not.toContain(`>${t.ad.trader}<`);
    }
    expect(renderToStaticMarkup(<AdCard ad={car} locale="en" t={getDictionary("en")} now={now} />)).not.toContain(getDictionary("en").ad.verifiedBusiness);
  });

  it("says what a rent's price is for, after the price (K-2-10)", () => {
    const rent: SearchAdCard = { ...car, ad_type: "rent", price: { amount_minor: 5_000_000, currency: "LKR", period: "month" } };

    expect(renderToStaticMarkup(<AdCard ad={rent} locale="en" t={getDictionary("en")} now={now} />)).toMatch(/Rs\. 50,000<span[^>]*>per month<\/span>/);
    expect(renderToStaticMarkup(<AdCard ad={rent} locale="si" t={getDictionary("si")} now={now} />)).toContain(">මාසයකට</span>");
    expect(renderToStaticMarkup(<AdCard ad={rent} locale="ta" t={getDictionary("ta")} now={now} />)).toContain(">மாதத்துக்கு</span>");
    // A sale's price stands alone.
    expect(renderToStaticMarkup(<AdCard ad={car} locale="en" t={getDictionary("en")} now={now} />)).not.toContain("per ");
  });

  it("says when there are no photos, and leaves out what an ad does not have", () => {
    const t = getDictionary("en");
    const markup = renderToStaticMarkup(
      <AdCard ad={{ ...car, title: "Wanted: a car", text_lang: null, photo: null, photo_count: 0, price: null, facts: [], seller_kind: "private", seller_phone_verified: false, place: null }} locale="en" t={t} now={now} priority />,
    );

    expect(markup).toContain(t.ad.noPhotos);
    expect(markup).not.toContain("<img");
    expect(markup).not.toContain("Rs.");
    expect(markup).not.toContain(t.ad.trader);
    expect(markup).not.toContain(t.ad.phoneVerified);
    expect(markup).not.toContain(" lang=");
    expect(markup).toContain("2 hours ago");
  });

  it("lets data saver hold back a card's photo below the first ones, never theirs (K-4-23)", () => {
    const t = getDictionary("ta");
    const later = renderToStaticMarkup(<AdCard ad={car} locale="ta" t={t} now={now} />);
    const first = renderToStaticMarkup(<AdCard ad={car} locale="ta" t={t} now={now} priority />);

    expect(later).toMatch(/<img[^>]*data-saver-defer=""/);
    expect(later).toContain('data-saver-only=""');
    expect(later).toContain(t.pwa.photoHidden);
    expect(first).not.toContain("data-saver-defer");
    expect(first).not.toContain(t.pwa.photoHidden);
  });

  it("counts opening a search result with its place in the results, and only a result (K-4-25)", () => {
    const t = getDictionary("en");
    const result = renderToStaticMarkup(<AdCard ad={car} locale="en" t={t} now={now} result={{ position: 27, page: 2 }} />);
    const elsewhere = renderToStaticMarkup(<AdCard ad={car} locale="en" t={t} now={now} />);

    expect(result).toContain('data-event="search.click"');
    expect(result).toContain("{&quot;position&quot;:27,&quot;page&quot;:2}");
    expect(elsewhere).not.toContain("data-event=");
  });

  it("titles a card h2 on a page whose list follows its h1 (no skipped heading level)", () => {
    const t = getDictionary("si");
    const markup = renderToStaticMarkup(<AdCard ad={car} locale="si" t={t} now={now} level={2} />);

    expect(markup).toContain('<h2 class="line-clamp-2 font-semibold leading-snug" lang="si">');
    expect(markup).not.toContain("<h3");
  });
});

describe("a results page with nothing found (K-3-10)", () => {
  it("links to what to leave out, each with its count, keeping the rest", () => {
    const t = getDictionary("en").search;
    const address = { q: "axio", place: "kandy", category: "cars", fuel: "diesel", sort: "newest" };
    const markup = renderToStaticMarkup(
      <Relax locale="en" t={t} address={address} options={[{ kind: "words", count: 2 }, { kind: "filters", count: 1200 }, { kind: "place", count: 3 }, { kind: "category", count: 4 }]} />,
    );

    expect(markup).toContain('href="/en/ads/kandy/cars?fuel=diesel&amp;sort=newest">Without “axio”: 2</a>');
    expect(markup).toContain('href="/en/ads/kandy/cars?q=axio&amp;sort=newest">Without the filters: 1,200</a>');
    expect(markup).toContain('href="/en/ads/sri-lanka/cars?fuel=diesel&amp;q=axio&amp;sort=newest">In all of Sri Lanka: 3</a>');
    expect(markup).toContain('href="/en/ads/kandy?q=axio&amp;sort=newest">In all categories: 4</a>');
  });

  it("pages through the results with links", () => {
    const t = getDictionary("ta").search;
    const first = renderToStaticMarkup(<Pages locale="ta" t={t} address={{ category: "cars" }} page={1} last={3} />);
    const middle = renderToStaticMarkup(<Pages locale="ta" t={t} address={{ category: "cars", page: "2" }} page={2} last={3} />);

    expect(first).not.toContain(t.previous);
    expect(first).toContain('href="/ta/ads/sri-lanka/cars?page=2"');
    expect(first).toContain("பக்கம் 1 / 3");
    expect(middle).toMatch(/rel="prev nofollow"[^>]*href="\/ta\/ads\/sri-lanka\/cars"/);
    expect(middle).toMatch(/rel="next nofollow"[^>]*href="\/ta\/ads\/sri-lanka\/cars\?page=3"/);
  });
});

describe("the hint of a search's words (K-3-09)", () => {
  it("offers the item the words name in its category, with its filters and count, keeping the place", () => {
    const t = getDictionary("en").search;
    const markup = renderToStaticMarkup(
      <Hint
        locale="en"
        t={t}
        address={{ q: "axio", place: "kandy" }}
        hint={{ kind: "item", label: "Toyota Axio", context: ["Vehicles", "Cars"], target: { q: null, category: "cars", filters: { vehicle_brand: "toyota", vehicle_model: "toyota_axio" } }, count: 12 }}
      />,
    );

    expect(markup).toContain('href="/en/ads/kandy/cars?vehicle_brand=toyota&amp;vehicle_model=toyota_axio"');
    expect(markup).toContain("Looking for Toyota Axio in Vehicles › Cars?");
    expect(markup).toContain("12 ads");
  });
});
