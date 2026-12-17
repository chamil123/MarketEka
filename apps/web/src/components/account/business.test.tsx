import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import type { BusinessAccount, BusinessPlan } from "@/lib/api/business";
import { BusinessApplication } from "./BusinessApplication";
import { BusinessPlanCard } from "./BusinessPlanCard";
import { BusinessStatus } from "./BusinessStatus";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: () => undefined }) }));

const empty: BusinessAccount = {
  business: null,
  verification: null,
  can_apply: true,
  types: [
    { value: "sole_proprietorship", label: "Sole proprietorship" },
    { value: "company", label: "Company" },
  ],
  documents: [{ value: "business_registration", label: "Business registration certificate" }],
  max_photos: 3,
  max_mb: 10,
  shop: null,
  membership: null,
  leads: null,
};

const rejected: BusinessAccount = {
  ...empty,
  business: { id: "01JBUSINESS000000000000000", name: "Lanka Motors", type: "sole_proprietorship", type_label: "Sole proprietorship", registration_no: "WCO/12345", city: null, verification: "rejected", verified_at: null },
  verification: {
    status: "rejected",
    document: "business_registration",
    document_label: "Business registration certificate",
    photos: 1,
    sent_at: "2026-12-08T04:00:00Z",
    decided_at: "2026-12-09T04:00:00Z",
    reason: { code: "unreadable", label: "We could not read the photo", help: "Take the photo again in good light." },
    note: "The bottom of the page is dark.",
  },
};

function form(locale: (typeof LOCALES)[number], account: BusinessAccount, again = false) {
  const t = getDictionary(locale);
  return renderToStaticMarkup(<BusinessApplication locale={locale} account={account} again={again} t={{ ...t.account.business.form, network: t.errors.network, unknown: t.errors.unknown }} />);
}

describe("a business account (K-5-01)", () => {
  it("asks for the name, kind, number, paper and photos, in every language", () => {
    for (const locale of LOCALES) {
      const f = getDictionary(locale).account.business.form;
      const html = form(locale, empty);
      for (const label of [f.title, f.name, f.type, f.registration, f.document, f.photos, f.send]) expect(html).toContain(label);
      expect(html).toContain(fill(f.photosHint, { max: 3, mb: 10 }));
      expect(html).toMatch(/<input[^>]*type="file"[^>]*accept="image\/jpeg,image\/png,image\/webp"/);
      expect(html).toContain('name="photos[]"');
    }
  });

  it("offers new papers after a refusal, with what was given before", () => {
    const f = getDictionary("en").account.business.form;
    const html = form("en", rejected, true);
    expect(html).toContain(f.again);
    expect(html).toContain('value="Lanka Motors"');
    expect(html).toContain('value="WCO/12345"');
  });

  it("says why a business was not verified and what to do", () => {
    const t = getDictionary("en");
    const html = renderToStaticMarkup(<BusinessStatus account={rejected} locale="en" t={t} />);
    expect(html).toContain(fill(t.account.business.status.rejected, { name: "Lanka Motors" }));
    expect(html).toContain("We could not read the photo");
    expect(html).toContain("Take the photo again in good light.");
    expect(html).toContain("The bottom of the page is dark.");
    expect(html).toContain(fill(t.account.business.checkedOn, { date: "9 Dec 2026" }));
  });

  it("shows the badge once verified, and nothing before applying", () => {
    const t = getDictionary("ta");
    const verified: BusinessAccount = {
      ...rejected,
      can_apply: false,
      business: { ...rejected.business!, verification: "verified", verified_at: "2026-12-09T04:00:00Z" },
      verification: { ...rejected.verification!, status: "approved", reason: null, note: null },
    };
    const html = renderToStaticMarkup(<BusinessStatus account={verified} locale="ta" t={t} />);
    expect(html).toContain(t.ad.verifiedBusiness);
    expect(html).toContain(fill(t.account.business.status.verified, { name: "Lanka Motors" }));
    expect(html).not.toContain("We could not read the photo");
    expect(renderToStaticMarkup(<BusinessStatus account={empty} locale="ta" t={t} />)).toBe("");
  });
});

describe("a verified business's plan (K-6-09)", () => {
  const plan: BusinessPlan = {
    code: "pro",
    name: "Business Pro",
    until: "2027-12-10T04:00:00Z",
    booked_until: "2027-12-10T04:00:00Z",
    offer: "launch_offer",
    features: { live_ads: 200, team_members: 6, bumps_per_month: 10, top_ads_per_month: 2, full_statistics: true, scheduled_bumps: true },
    limits: false,
  };

  it("says which plan, until when, that the launch offer charges nothing, and that it never renews, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const p = t.account.business.plan;
      const markup = renderToStaticMarkup(<BusinessPlanCard plan={plan} locale={locale} t={t} />);
      expect(markup).toContain("Business Pro");
      expect(markup).toContain(p.launchOffer);
      expect(markup).toContain(p.noLimit);
      expect(markup).toContain(p.noRenewal);
      expect(markup).toContain(`href="/${locale}/pricing"`);
      expect(markup).not.toContain("{date}");
    }
    const en = renderToStaticMarkup(<BusinessPlanCard plan={plan} locale="en" t={getDictionary("en")} />);
    expect(en).toContain("Until 10 Dec 2027");
  });

  it("gives the live-ad allowance once limits apply, and says when another plan follows", () => {
    const t = getDictionary("en");
    const markup = renderToStaticMarkup(<BusinessPlanCard plan={{ ...plan, offer: null, limits: true, booked_until: "2028-01-09T04:00:00Z" }} locale="en" t={t} />);
    expect(markup).toContain("Up to 200 live ads.");
    expect(markup).toContain("Another plan follows, until 9 Jan 2028.");
    expect(markup).not.toContain(t.account.business.plan.launchOffer);
    expect(markup).not.toContain("/account/business/plan");
  });

  it("links to buying the next plan while members can buy (K-6-09)", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const markup = renderToStaticMarkup(<BusinessPlanCard plan={plan} locale={locale} t={t} buy />);
      expect(markup).toContain(`href="/${locale}/account/business/plan"`);
      expect(markup).toContain(t.checkout.plan.buy);
    }
  });
});
