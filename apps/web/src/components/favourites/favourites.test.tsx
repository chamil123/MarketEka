import { renderToStaticMarkup } from "react-dom/server";
import { afterEach, describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { browserApi } from "@/lib/api/browser";
import type { SavedAdsPage } from "@/lib/api/favourites";
import { loadSaved, resetSaved, savedNow, setSaved } from "@/lib/member/favourites";
import { FavouriteButton } from "./FavouriteButton";
import { favouriteText } from "./favouriteText";
import { SavedAds } from "./SavedAds";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/si/ads" }));

type Api = ReturnType<typeof browserApi>;
const t = getDictionary("si");
const id = "01M8FZX2RVG0TVW4JPENH73C27";

/** A stand-in for the API client: answers with these statuses. */
function fakeApi(ids: string[] | null, status = 200, write = 204) {
  const answer = (code: number, data?: unknown) => Promise.resolve({ data, error: code >= 400 ? { error: { code: "favourites_full", message: "Full." } } : undefined, response: { ok: code < 300, status: code } });
  return {
    GET: vi.fn(() => answer(status, ids === null ? undefined : { data: ids })),
    PUT: vi.fn(() => answer(write)),
    DELETE: vi.fn(() => answer(write)),
  } as unknown as Api & { GET: ReturnType<typeof vi.fn>; PUT: ReturnType<typeof vi.fn>; DELETE: ReturnType<typeof vi.fn> };
}

afterEach(() => resetSaved());

describe("the heart (K-4-11)", () => {
  it("is a toggle button, not pressed until the saved ads are known, labelled on a card", () => {
    const markup = renderToStaticMarkup(<FavouriteButton id={id} locale="si" t={favouriteText(t)} />);
    expect(markup).toMatch(/^<button type="button" aria-pressed="false" aria-label="[^"]+"/);
    expect(markup).toContain(`aria-label="${t.favourites.save}"`);
    expect(markup).toContain("<svg");
  });

  it("says Save in words on the ad page", () => {
    const markup = renderToStaticMarkup(<FavouriteButton id={id} locale="si" t={favouriteText(t)} variant="page" />);
    expect(markup).not.toContain("aria-label");
    expect(markup).toContain(`<span>${t.favourites.saveShort}</span>`);
  });

  it("is drawn unpressed on the server whatever is saved: the page is the same for everyone", () => {
    resetSaved({ status: "member", ids: new Set([id]) });
    const markup = renderToStaticMarkup(<FavouriteButton id={id} locale="si" t={favouriteText(t)} variant="page" />);
    expect(markup).toContain('aria-pressed="false"');
    expect(markup).not.toContain(t.favourites.saved);
  });
});

describe("the saved ads in the browser (K-4-11)", () => {
  it("asks once for every heart of the page, and knows a guest", async () => {
    const api = fakeApi([id]);
    await Promise.all([loadSaved(api), loadSaved(api), loadSaved(api)]);
    expect(api.GET).toHaveBeenCalledTimes(1);
    expect(savedNow()).toEqual({ status: "member", ids: new Set([id]) });

    resetSaved();
    await loadSaved(fakeApi(null, 401));
    expect(savedNow()).toEqual({ status: "guest" });
  });

  it("changes the heart at once, and puts it back with the API's words when refused", async () => {
    resetSaved({ status: "member", ids: new Set() });
    expect(await setSaved(fakeApi([]), id, true, "?")).toEqual({ status: "ok" });
    expect(savedNow()).toEqual({ status: "member", ids: new Set([id]) });

    expect(await setSaved(fakeApi([], 200, 409), "01M8OTHER00000000000000000", true, "?")).toEqual({ status: "failed", message: "Full." });
    expect(savedNow()).toEqual({ status: "member", ids: new Set([id]) });

    const remove = fakeApi([]);
    await setSaved(remove, id, false, "?");
    expect(remove.DELETE).toHaveBeenCalledTimes(1);
    expect(savedNow()).toEqual({ status: "member", ids: new Set() });
  });

  it("sends a guest to sign in instead", async () => {
    resetSaved({ status: "guest" });
    const api = fakeApi([]);
    expect(await setSaved(api, id, true, "?")).toEqual({ status: "guest" });
    expect(api.PUT).not.toHaveBeenCalled();
  });
});

describe("the saved ads page (K-4-11)", () => {
  const card = {
    id, slug: "toyota-axio-2017", title: "Toyota Axio 2017", text_lang: "en", ad_type: "sell" as const, price: null, place: null, facts: [],
    photo: null, photo_count: 0, seller_kind: "private", seller_phone_verified: true, seller_verified_business: false, urgent: false, reserved: false, published_at: null,
  };
  const page = (ads: SavedAdsPage["ads"]): SavedAdsPage => ({ total: ads.length, page: 1, per_page: 24, last_page: 1, ads });
  const render = (value: SavedAdsPage) => renderToStaticMarkup(<SavedAds page={value} locale="si" t={t} now={new Date("2026-12-06T06:00:00Z")} />);

  it("draws each saved ad as its card, and says when one is no longer on the site", () => {
    const markup = render(page([{ ad: card, available: true, shown: true, price_was_minor: null }, { ad: { ...card, id: "01M8SOLD000000000000000000", title: "Honda Fit" }, available: false, shown: true, price_was_minor: null }]));
    expect(markup).toContain(`href="/si/ad/toyota-axio-2017-${id}"`);
    expect(markup).toContain("Honda Fit");
    expect(markup.match(new RegExp(t.favourites.unavailable, "g"))).toHaveLength(1);
  });

  it("says what a cheaper ad cost when it was saved, in every language (K-5-16)", () => {
    const cheaper = { ...card, price: { amount_minor: 450_000_000, currency: "LKR", period: null } };
    for (const locale of ["en", "si", "ta"] as const) {
      const words = getDictionary(locale);
      const html = renderToStaticMarkup(<SavedAds page={page([{ ad: cheaper, available: true, shown: true, price_was_minor: 485_000_000 }])} locale={locale} t={words} now={new Date("2026-12-06T06:00:00Z")} />);
      expect(html).toContain(words.favourites.priceWas.split("{price}")[0]);
      expect(html).toContain("4,850,000");
      const same = renderToStaticMarkup(<SavedAds page={page([{ ad: cheaper, available: true, shown: true, price_was_minor: null }])} locale={locale} t={words} now={new Date("2026-12-06T06:00:00Z")} />);
      expect(same).not.toContain("4,850,000");
    }
  });

  it("keeps an ad whose page is gone as its title, without a link, to take it off", () => {
    const markup = render(page([{ ad: card, available: false, shown: false, price_was_minor: null }]));
    expect(markup).not.toContain("href=");
    expect(markup).toContain("Toyota Axio 2017");
    expect(markup).toContain('aria-pressed="false"');
  });

  it("says when nothing is saved", () => {
    expect(render(page([]))).toContain(t.favourites.empty);
  });
});
