import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES, type Locale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount } from "@/i18n/format";
import { audit } from "@/lib/a11y/audit";
import { teamAdFilters, type TeamAd, type TeamAdFilters, type TeamAdsAnswer, type TeamAdsPage } from "@/lib/api/business";
import { TeamAdsScreen, teamAdsHref } from "./TeamAdsArea";
import { TEAM_AD_FLAG_SWITCHES } from "@/lib/api/teamAds";
import { flagTargets, inParts } from "./TeamAdsList";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: () => undefined, push: () => undefined }) }));

const now = new Date("2026-12-14T06:00:00Z");
const OWNER = "01M8KWNER00000000000000000";
const AGENT = "01M8AGENT00000000000000000";

/** As React writes text into HTML. */
const escaped = (text: string) => text.replaceAll("'", "&#x27;").replaceAll('"', "&quot;");

const live: TeamAd = {
  id: "01M8AD000000000000000000AA",
  slug: "toyota-axio-2017",
  title: "Toyota Axio 2017",
  text_lang: "en",
  status: "live",
  held: false,
  reserved: false,
  auto_renew: false,
  shown: true,
  category: { slug: "cars", path: ["Vehicles", "Cars"] },
  ad_type: "sell",
  price: { amount_minor: 485_000_000, currency: "LKR" },
  price_period: null,
  cover_url: "https://api.test/p1/thumb",
  seller: { id: OWNER, name: "Nimal Perera", you: true },
  expires_at: "2026-12-24T06:00:00Z",
  published_at: "2026-11-24T06:00:00Z",
  updated_at: "2026-12-13T06:00:00Z",
  actions: { pause: true, resume: false, sold: true, renew: false, price: true, reserved: false, auto_renew: false },
};

const paused: TeamAd = {
  ...live,
  id: "01M8AD000000000000000000BB",
  slug: "annex-for-rent-kandy",
  title: "කන්ද උඩ නිවාසය",
  text_lang: "si",
  status: "paused",
  shown: false,
  category: { slug: "houses-for-rent", path: ["Property", "Houses for rent"] },
  ad_type: "rent",
  price: { amount_minor: 4_500_000, currency: "LKR" },
  price_period: "month",
  cover_url: null,
  seller: { id: AGENT, name: "Kamal Silva", you: false },
  actions: { pause: false, resume: true, sold: true, renew: false, price: true, reserved: false, auto_renew: false },
};

const wanted: TeamAd = {
  ...live,
  id: "01M8AD000000000000000000CC",
  slug: "wanted-van",
  title: "Wanted: a van",
  status: "expired",
  shown: false,
  held: true,
  ad_type: "wanted",
  price: null,
  seller: { id: AGENT, name: null, you: false },
  expires_at: "2026-12-01T06:00:00Z",
  actions: { pause: false, resume: false, sold: false, renew: true, price: false, reserved: false, auto_renew: false },
};

const page: TeamAdsPage = {
  data: [live, paused, wanted],
  meta: {
    page: 1,
    last_page: 2,
    total: 53,
    counts: { all: 53, pending_review: 0, live: 40, returned: 0, paused: 8, sold: 3, expired: 2, removed: 0 },
    categories: [
      { slug: "cars", name: "Cars" },
      { slug: "houses-for-rent", name: "Houses for rent" },
    ],
    whole_team: true,
    team: [
      { id: OWNER, name: "Nimal Perera", role: "owner", role_label: "Owner", you: true },
      { id: AGENT, name: "Kamal Silva", role: "agent", role_label: "Agent", you: false },
    ],
    bulk_max: 50,
  },
};

const agentPage: TeamAdsPage = {
  data: [{ ...paused, seller: { ...paused.seller!, you: true } }],
  meta: { ...page.meta, last_page: 1, total: 1, counts: { ...page.meta.counts, all: 1, live: 0, paused: 1, sold: 0, expired: 0 }, categories: [{ slug: "houses-for-rent", name: "Houses for rent" }], whole_team: false, team: [] },
};

function render(answer: TeamAdsAnswer, locale: Locale = "en", filters: TeamAdFilters = {}) {
  return renderToStaticMarkup(<TeamAdsScreen answer={answer} filters={filters} locale={locale} t={getDictionary(locale)} now={now} />);
}

describe("the team's ads (K-5-05)", () => {
  it("passes the accessibility audit in every language, for the owner and for an agent", () => {
    for (const locale of LOCALES) {
      expect(audit(render({ status: "ok", ads: page }, locale))).toEqual([]);
      expect(audit(render({ status: "ok", ads: page }, locale, { status: "live", category: "cars", member: AGENT, q: "axio", page: 2 }))).toEqual([]);
      expect(audit(render({ status: "ok", ads: agentPage }, locale))).toEqual([]);
      expect(audit(render({ status: "ok", ads: { ...page, data: [] } }, locale, { status: "sold" }))).toEqual([]);
      expect(audit(render({ status: "ok", ads: { ...page, data: [] } }, locale))).toEqual([]);
      for (const status of ["guest", "none", "notVerified", "closed", "unavailable"] as const) expect(audit(render({ status }, locale))).toEqual([]);
    }
  });

  it("shows each ad: its link while buyers can open it, price, status, days left, category and whose it is", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const a = t.account.business.ads;
      const markup = render({ status: "ok", ads: page }, locale);

      // Only an ad on the site links to its page; the title keeps its own language.
      expect(markup).toContain(`href="/${locale}/ad/toyota-axio-2017-01M8AD000000000000000000AA"`);
      expect(markup).not.toContain("/ad/annex-for-rent-kandy");
      expect(markup).toContain('lang="si">කන්ද උඩ නිවාසය</span>');
      expect(markup).toContain(t.account.myAds.statuses.live);
      expect(markup).toContain(fill(t.account.myAds.daysLeft, { days: 10 }));
      expect(markup).toContain(t.account.myAds.held);
      expect(markup).toContain(a.noPrice);
      expect(markup).toContain(a.yourAd);
      expect(markup).toContain(escaped(fill(a.adOf, { name: "Kamal Silva" })));
      expect(markup).toContain(escaped(fill(a.adOf, { name: a.unnamed })));
      expect(markup).toContain("Houses for rent");
      // A box to choose each ad, named by its title.
      expect(markup).toContain(`aria-label="${escaped(fill(a.choose, { title: "Toyota Axio 2017" }))}"`);
      expect(markup.match(/type="checkbox"/g)).toHaveLength(3);
      // Nothing chosen yet: the hint, not the changes.
      expect(markup).toContain(escaped(fill(a.chosen, { count: 0 })));
      expect(markup).toContain(escaped(a.hint));
      expect(markup).not.toContain(escaped(fill(a.pause, { count: 1 })));
      expect(markup).toContain(a.wholeTeam);
    }
  });

  it("filters by status with counts, category, whose ads and words, keeping the chosen status", () => {
    const a = getDictionary("en").account.business.ads;
    const markup = render({ status: "ok", ads: page }, "en", { status: "live", q: "axio" });

    expect(markup).toContain(`href="/en/account/business/ads?q=axio"`);
    expect(markup).toContain(`Live ${formatCount(40)}`);
    expect(markup).toContain(`href="/en/account/business/ads?status=paused&amp;q=axio"`);
    // Statuses no ad has are left out.
    expect(markup).not.toContain("status=returned");
    expect(markup).toContain('<input type="hidden" name="status" value="live"/>');
    expect(markup).toContain('id="team-ads-category"');
    expect(markup).toContain('<option value="houses-for-rent">Houses for rent</option>');
    expect(markup).toContain(`<option value="${AGENT}">Kamal Silva · Agent</option>`);
    expect(markup).toContain(`Nimal Perera (${a.you}) · Owner`);
    expect(markup).toContain('value="axio"');
    // "Clear" keeps the status.
    expect(markup).toContain(`href="/en/account/business/ads?status=live"`);
    // The next page keeps the filters.
    expect(markup).toContain(`href="/en/account/business/ads?status=live&amp;q=axio&amp;page=2"`);
  });

  it("shows an agent only their own ads: no choice of whose, and no choice of one category", () => {
    const a = getDictionary("en").account.business.ads;
    const markup = render({ status: "ok", ads: agentPage });

    expect(markup).toContain(a.agentNote);
    expect(markup).not.toContain('id="team-ads-member"');
    expect(markup).not.toContain('id="team-ads-category"');
    expect(markup).toContain(a.yourAd);
    expect(markup).not.toContain(`aria-label="${a.pages}"`);
  });

  it("says when there are no ads, and offers to clear filters that match none", () => {
    const a = getDictionary("en").account.business.ads;
    expect(render({ status: "ok", ads: { ...page, data: [] } })).toContain(escaped(a.empty));
    const filtered = render({ status: "ok", ads: { ...page, data: [] } }, "en", { q: "bus" });
    expect(filtered).toContain(a.emptyFilter);
    expect(filtered).toContain(`href="/en/account/business/ads">${a.clear}</a>`);
  });

  it("explains each state: signed out, in no team, not verified, closed, unavailable", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const a = t.account.business.ads;
      expect(render({ status: "guest" }, locale)).toContain(`/${locale}/sign-in?next=%2F${locale}%2Faccount%2Fbusiness%2Fads`);
      expect(render({ status: "none" }, locale)).toContain(escaped(a.none));
      expect(render({ status: "notVerified" }, locale)).toContain(escaped(a.notVerified));
      expect(render({ status: "closed" }, locale)).toContain(escaped(t.account.business.closed));
      expect(render({ status: "unavailable" }, locale)).toContain(escaped(t.account.business.unavailable));
    }
  });

  it("reads the filters from the address, dropping what is not one", () => {
    expect(teamAdFilters({ status: "paused", category: "houses-for-rent", member: AGENT, q: "  annex  ", page: "3" })).toEqual({
      status: "paused",
      category: "houses-for-rent",
      member: AGENT,
      q: "annex",
      page: 3,
    });
    expect(teamAdFilters({ status: "draft", category: "../cars", member: "me", q: "   ", page: "-2" })).toEqual({});
    expect(teamAdFilters({ q: "x".repeat(150), status: ["live", "sold"] })).toEqual({ q: "x".repeat(100) });
  });

  it("builds the list's address in each language", () => {
    expect(teamAdsHref("si", {})).toBe("/si/account/business/ads");
    expect(teamAdsHref("ta", { status: "sold", page: 2 })).toBe("/ta/account/business/ads?status=sold&page=2");
    expect(teamAdsHref("en", { status: undefined, page: 1, member: AGENT })).toBe(`/en/account/business/ads?member=${AGENT}`);
  });

  it("sends the chosen ads in parts no larger than one change may name", () => {
    expect(inParts([1, 2, 3, 4, 5], 2)).toEqual([[1, 2], [3, 4], [5]]);
    expect(inParts([1, 2, 3], 50)).toEqual([[1, 2, 3]]);
    expect(inParts([], 50)).toEqual([]);
    expect(inParts([1, 2], 0)).toEqual([[1], [2]]);
  });
});

describe("reserved and renewing by itself, for the team (K-5-07)", () => {
  const [reserve, available, renewOn, renewOff] = TEAM_AD_FLAG_SWITCHES;
  const trader = { ...live, id: "T1", actions: { ...live.actions, reserved: true, auto_renew: true } };
  const held = { ...live, id: "T2", reserved: true, actions: { ...live.actions, reserved: true } };

  it("switches only the ads that allow it and are not already so", () => {
    expect(flagTargets([trader, held, wanted], reserve).map((ad) => ad.id)).toEqual(["T1"]);
    expect(flagTargets([trader, held, wanted], available).map((ad) => ad.id)).toEqual(["T2"]);
    expect(flagTargets([trader, held, wanted], renewOn).map((ad) => ad.id)).toEqual(["T1"]);
    expect(flagTargets([{ ...trader, auto_renew: true }], renewOff).map((ad) => ad.id)).toEqual(["T1"]);
    expect(flagTargets([trader], renewOff)).toEqual([]);
  });

  it("tags a reserved ad and a live ad that renews by itself, in every language, and says what renewing means", () => {
    for (const locale of LOCALES) {
      const a = getDictionary(locale).account.business.ads;
      const markup = render({ status: "ok", ads: { ...page, data: [{ ...live, reserved: true, auto_renew: true }, paused] } }, locale);
      expect(markup).toContain(` · ${a.reservedTag}`);
      expect(markup).toContain(` · ${a.autoRenewTag}`);
      expect(markup).toContain(escaped(a.autoRenewNote));
      expect(audit(markup)).toEqual([]);
      for (const words of [a.reserve, a.available, a.autoRenewOn, a.autoRenewOff]) expect(words).toContain("{count}");
    }
  });
});
