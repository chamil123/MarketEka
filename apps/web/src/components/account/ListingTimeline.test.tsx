import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import type { MyListing } from "@/lib/api/posting";
import { ListingTimeline } from "./ListingTimeline";

const base: MyListing = {
  id: "01JLISTING00000000000000000",
  slug: "toyota-axio-2017",
  status: "pending_review",
  held: false,
  reserved: false,
  auto_renew: false,
  title: "Toyota Axio 2017",
  category: { slug: "cars", path: ["Vehicles", "Cars"] },
  ad_type: "sell",
  price: { amount_minor: 485_000_000, currency: "LKR" },
  price_period: null,
  place: { district: "Colombo", city: "Angulana" },
  cover_url: null,
  photo_count: 2,
  review: { mode: "risk_based", usual_minutes: 20 },
  history: [{ status: "pending_review", at: "2026-11-28T04:45:00Z", rule_code: null, rule: null, reason: null, by_team: null }],
  actions: { edit: false, pause: false, resume: false, sold: false, renew: false, delete: true, reserve: false },
  editing: null,
  submitted_at: "2026-11-28T04:45:00Z",
  published_at: null,
  expires_at: null,
  created_at: "2026-11-28T04:45:00Z",
  stats: { views: 0, reveals: 0, whatsapp: 0, chats: 0, saves: 0, days: [] },
};

const render = (listing: MyListing, locale: "en" | "si" = "en") =>
  renderToStaticMarkup(<ListingTimeline listing={listing} locale={locale} t={getDictionary(locale).account.ad} />);

describe("the ad's status page (K-2-08)", () => {
  it("shows a sent ad in review, with the usual time now", () => {
    const markup = render(base);

    expect(markup).toContain("Sent");
    expect(markup).toContain("28 Nov 2026, 10:15");
    expect(markup).toMatch(/aria-current="step"[^]*In review/);
    expect(markup).toContain("The usual time now: about 20 minutes.");
    expect(markup.match(/aria-current="step"/g)).toHaveLength(1);
  });

  it("shows a returned ad with the published rule and the reason, in the page's language", () => {
    const markup = render(
      {
        ...base,
        status: "returned",
        history: [
          ...base.history,
          {
            status: "returned",
            at: "2026-11-28T05:05:00Z",
            rule_code: "C04",
            rule: { title: "ඡායාරූප", explanation: "ඡායාරූප දැන්වීමේ භාණ්ඩය පෙන්විය යුතුය.", fix_hint: "භාණ්ඩයේම ඡායාරූපයක් එක් කරන්න." },
            reason: "Add a photo of the car itself, not a brochure.",
            by_team: null,
          },
        ],
      },
      "si",
    );

    expect(markup).toContain("වෙනස් කිරීම් සඳහා ආපසු එවන ලදී");
    expect(markup).toContain("නීතිය C04");
    expect(markup).toContain("Add a photo of the car itself, not a brochure.");
    expect(markup).toContain("නීතිය C04: ඡායාරූප");
    expect(markup).toContain("භාණ්ඩයේම ඡායාරූපයක් එක් කරන්න.");
    expect(markup).toContain('href="/si/rules#C04"');
    expect(markup).not.toContain('aria-current="step"');
  });

  it("shows a live ad with the day it ends", () => {
    const markup = render({
      ...base,
      status: "live",
      published_at: "2026-11-28T05:00:00Z",
      expires_at: "2027-01-27T05:00:00Z",
      history: [...base.history, { status: "live", at: "2026-11-28T05:00:00Z", rule_code: null, rule: null, reason: null, by_team: null }],
    });

    expect(markup).toContain("Live");
    expect(markup).toContain("On Marketeka until 27 Jan 2027.");
  });

  it("says who in the business's team made the latest move (K-5-05), and nothing for the seller's own", () => {
    const live = { ...base, status: "live" as const, published_at: "2026-11-28T05:00:00Z", expires_at: "2027-01-27T05:00:00Z" };
    const paused = (by_team: MyListing["history"][number]["by_team"]) =>
      render({
        ...live,
        status: "paused",
        history: [
          ...base.history,
          { status: "live", at: "2026-11-28T05:00:00Z", rule_code: null, rule: null, reason: null, by_team: null },
          { status: "paused", at: "2026-11-30T05:00:00Z", rule_code: null, rule: null, reason: null, by_team },
        ],
      });
    const t = getDictionary("en").account.ad;

    expect(paused({ name: "Kamal Silva" })).toContain("Changed by Kamal Silva, in your business&#x27;s team.");
    expect(paused({ name: null })).toContain(t.byTeamUnnamed.replaceAll("'", "&#x27;"));
    expect(paused(null)).not.toContain("Changed by");
    // A team member's earlier move says nothing once the ad has moved on.
    expect(
      render({
        ...live,
        history: [
          ...base.history,
          { status: "paused", at: "2026-11-29T05:00:00Z", rule_code: null, rule: null, reason: null, by_team: { name: "Kamal Silva" } },
          { status: "live", at: "2026-11-30T05:00:00Z", rule_code: null, rule: null, reason: null, by_team: null },
        ],
      }),
    ).not.toContain("Changed by");
  });
});
