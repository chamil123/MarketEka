import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { TrustFacts } from "@/components/trust/TrustFacts";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { audit } from "@/lib/a11y/audit";
import type { IdentityCheck } from "@/lib/api/identity";
import { IdentityCheckForm } from "./IdentityCheckForm";
import { IdentityCheckStatus } from "./IdentityCheckStatus";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: () => undefined }) }));

const empty: IdentityCheck = {
  checked: false,
  check: null,
  can_apply: true,
  documents: [
    { value: "national_id", label: "National identity card (NIC)" },
    { value: "passport", label: "Passport" },
    { value: "driving_licence", label: "Driving licence" },
  ],
  max_photos: 3,
  max_mb: 10,
};

const rejected: IdentityCheck = {
  ...empty,
  check: {
    status: "rejected",
    document: "national_id",
    document_label: "National identity card (NIC)",
    photos: 1,
    sent_at: "2026-12-08T04:00:00Z",
    decided_at: "2026-12-09T04:00:00Z",
    reason: { code: "unreadable", label: "We could not read the photo", help: "Take the photo again in good light." },
    note: "The corner is cut off.",
  },
};

describe("the optional identity check (K-5-10)", () => {
  it("asks for the name, paper, number and photos, in every language, and passes the accessibility audit", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const f = t.account.identity.form;
      const html = renderToStaticMarkup(<IdentityCheckForm locale={locale} check={empty} again={false} t={{ ...f, network: t.errors.network, unknown: t.errors.unknown }} />);
      for (const label of [f.title, f.name, f.nameHint, f.document, f.number, f.numberHint, f.photos, f.send]) expect(html).toContain(label);
      expect(html).toContain(fill(f.photosHint, { max: 3, mb: 10 }));
      expect(html).toMatch(/<input[^>]*type="file"[^>]*accept="image\/jpeg,image\/png,image\/webp"/);
      expect(html).toContain('name="photos[]"');
      expect(html).toContain("Driving licence");
      // The number is never remembered by the browser.
      expect(html).toMatch(/<input[^>]*name="number"[^>]*autoComplete="off"|<input[^>]*autoComplete="off"[^>]*name="number"/i);
      expect(audit(html)).toEqual([]);
    }
  });

  it("says why an identity was not checked and what to do, and offers a new photo", () => {
    const t = getDictionary("en");
    const html = renderToStaticMarkup(<IdentityCheckStatus check={rejected} locale="en" t={t} />);
    expect(html).toContain(t.account.identity.status.rejected);
    expect(html).toContain("We could not read the photo");
    expect(html).toContain("Take the photo again in good light.");
    expect(html).toContain("The corner is cut off.");
    expect(html).toContain(fill(t.account.identity.checkedOn, { date: "9 Dec 2026" }));
    expect(audit(html)).toEqual([]);

    const f = t.account.identity.form;
    expect(renderToStaticMarkup(<IdentityCheckForm locale="en" check={rejected} again t={{ ...f, network: t.errors.network, unknown: t.errors.unknown }} />)).toContain(f.again);
  });

  it("shows the mark once checked, each other state in words, and nothing before a paper is sent", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const checked: IdentityCheck = { ...rejected, checked: true, can_apply: false, check: { ...rejected.check!, status: "approved", reason: null, note: null } };
      const html = renderToStaticMarkup(<IdentityCheckStatus check={checked} locale={locale} t={t} />);
      expect(html).toContain(t.ad.idChecked);
      expect(html).toContain(t.account.identity.status.approved);
      expect(html).not.toContain("We could not read the photo");
      for (const status of ["pending", "revoked", "withdrawn"] as const) {
        const other: IdentityCheck = { ...rejected, check: { ...rejected.check!, status, reason: null, note: null } };
        const markup = renderToStaticMarkup(<IdentityCheckStatus check={other} locale={locale} t={t} />);
        expect(markup).toContain(t.account.identity.status[status]);
        // The withdrawal's own sentence names the mark; the badge itself is gone.
        if (status !== "revoked") expect(markup).not.toContain(t.ad.idChecked);
        expect(markup).not.toContain("<svg");
      }
      expect(renderToStaticMarkup(<IdentityCheckStatus check={empty} locale={locale} t={t} />)).toBe("");
    }
  });

  it("puts \u201cID checked\u201d among a seller's facts only when the API says so", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const facts = { phone_verified: true, member_since: "2026-03-01T00:00:00Z" };
      expect(renderToStaticMarkup(<TrustFacts facts={{ ...facts, id_checked: true }} locale={locale} t={t} />)).toContain(t.ad.idChecked);
      expect(renderToStaticMarkup(<TrustFacts facts={{ ...facts, id_checked: false }} locale={locale} t={t} />)).not.toContain(t.ad.idChecked);
      expect(renderToStaticMarkup(<TrustFacts facts={facts} locale={locale} t={t} />)).not.toContain(t.ad.idChecked);
    }
  });
});
