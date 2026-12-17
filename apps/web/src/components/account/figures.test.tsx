import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { LOCALES, type Locale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { audit } from "@/lib/a11y/audit";
import { change, figureFilters, type BoostResult, type BusinessFigures, type FigureAd, type FiguresAnswer } from "@/lib/api/figures";
import { BoostResults } from "./BoostResults";
import { BusinessFiguresScreen, figuresHref } from "./BusinessFigures";

const OWNER = "01M8OWNER0000000000000000A";
const AGENT = "01M8AGENT0000000000000000A";

const counts = (views: number, contacts: number) => ({ views, reveals: contacts, whatsapp: 0, chats: 0, saves: 2, contacts });

const busy: FigureAd = {
  id: "01M8AD000000000000000000AA",
  slug: "toyota-axio-2017",
  title: "Toyota Axio 2017",
  text_lang: "en",
  status: "live",
  shown: true,
  category: { slug: "cars", name: "Cars" },
  seller: { id: OWNER, name: "Nimal Perera", you: true },
  figures: counts(60, 6),
  category_views: 27,
};
const quiet: FigureAd = { ...busy, id: "01M8AD000000000000000000AB", slug: "honda-fit", title: "හොන්ඩා ෆිට්", text_lang: "si", seller: { id: AGENT, name: "Kamal Silva", you: false }, figures: counts(12, 0), category_views: null };

const series = Array.from({ length: 7 }, (_, index) => ({ date: `2026-12-${String(8 + index).padStart(2, "0")}`, views: index * 3, contacts: index % 2 }));

const figures: BusinessFigures = {
  data: { days: 7, from: "2026-12-08", to: "2026-12-14", totals: counts(72, 6), previous: counts(60, 0), series, ads: [busy, quiet], ads_total: 3, quiet: [quiet] },
  meta: {
    periods: [30, 7, 90],
    whole_team: true,
    team: [
      { id: OWNER, name: "Nimal Perera", role: "owner", role_label: "Owner", you: true },
      { id: AGENT, name: "Kamal Silva", role: "agent", role_label: "Agent", you: false },
    ],
    quiet_min_views: 10,
  },
};

function render(answer: FiguresAnswer, locale: Locale = "en") {
  return renderToStaticMarkup(<BusinessFiguresScreen answer={answer} filters={{ days: 7 }} locale={locale} t={getDictionary(locale)} />);
}

describe("a business's figures (K-5-08)", () => {
  it("compares with the days before in words: up, down, the same, or none before", () => {
    expect(change(72, 60)).toEqual({ kind: "up", percent: 20 });
    expect(change(30, 60)).toEqual({ kind: "down", percent: 50 });
    expect(change(5, 5)).toEqual({ kind: "same" });
    expect(change(6, 0)).toEqual({ kind: "fresh" });
    expect(change(0, 0)).toEqual({ kind: "same" });
  });

  it("reads only a period and a member's id from the address", () => {
    expect(figureFilters({ days: "7", member: AGENT, q: "x" })).toEqual({ days: 7, member: AGENT });
    expect(figureFilters({ days: "seven", member: "<script>" })).toEqual({});
    expect(figuresHref("si", { days: 90 })).toBe("/si/account/business/figures?days=90");
    expect(figuresHref("en", {})).toBe("/en/account/business/figures");
  });

  it("shows the totals with their change, each day, the quiet ads and the ads by views, in every language, passing the audit", () => {
    for (const locale of LOCALES) {
      const f = getDictionary(locale).account.business.figures;
      const markup = render({ status: "ok", figures }, locale);
      expect(markup).toContain(fill(f.up, { percent: 20, days: 7, count: "60" }));
      expect(markup).toContain(fill(f.fresh, { days: 7 }));
      expect(markup).toContain(fill(f.lastDays, { days: 90 }));
      expect(markup).toContain('aria-current="page"');
      expect(markup.match(/<rect /g)).toHaveLength(7);
      expect(markup).toContain(f.table);
      expect(markup).toContain(f.quiet);
      expect(markup).toContain('lang="si" href="/' + locale + '/ad/honda-fit-01M8AD000000000000000000AB">හොන්ඩා ෆිට්</a>');
      expect(markup).toContain(fill(f.average, { category: "Cars", views: "27" }));
      expect(markup).toContain(fill(f.adsMore, { shown: 2, total: "3" }));
      expect(markup).toContain('name="member"');
      expect(audit(markup)).toEqual([]);
    }
  });

  it("says when there are no figures yet, and has a word for every state", () => {
    const empty = { ...figures, data: { ...figures.data, totals: counts(0, 0), previous: counts(0, 0), ads: [], quiet: [], ads_total: 0 } };
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      expect(render({ status: "ok", figures: empty }, locale)).toContain(t.account.business.figures.empty);
      for (const status of ["guest", "none", "notVerified", "closed", "unavailable"] as const) expect(audit(render({ status }, locale))).toEqual([]);
      expect(render({ status: "notVerified" }, locale)).toContain(t.account.business.figures.notVerified.replaceAll("'", "&#x27;"));
    }
    // An agent: no one else to choose.
    expect(render({ status: "ok", figures: { ...figures, meta: { ...figures.meta, whole_team: false, team: [] } } })).not.toContain('name="member"');
  });

  it("shows what each boost did beside the days before (K-5-08)", () => {
    const result: BoostResult = {
      product: "urgent_7d",
      name: "Urgent, 7 days",
      placement: "urgent",
      starts_at: "2026-12-10T04:00:00Z",
      ends_at: "2026-12-17T04:00:00Z",
      running: true,
      days: 3,
      before: counts(12, 1),
      during: counts(50, 3),
    };
    for (const locale of LOCALES) {
      const b = getDictionary(locale).account.myAds.boostResults;
      const markup = renderToStaticMarkup(<BoostResults results={[result]} locale={locale} t={b} />);
      expect(markup).toContain(b.running);
      expect(markup).toContain(fill(b.days, { days: 3 }));
      expect(markup).toContain(">50<");
      expect(audit(markup)).toEqual([]);
    }
    expect(renderToStaticMarkup(<BoostResults results={[]} locale="en" t={getDictionary("en").account.myAds.boostResults} />)).toBe("");
  });

  it("has every figures text in every language", () => {
    const en = getDictionary("en").account;
    for (const locale of ["si", "ta"] as const) {
      const other = getDictionary(locale).account;
      expect(Object.keys(other.business.figures).sort()).toEqual(Object.keys(en.business.figures).sort());
      expect(Object.keys(other.myAds.boostResults).sort()).toEqual(Object.keys(en.myAds.boostResults).sort());
    }
  });
});
