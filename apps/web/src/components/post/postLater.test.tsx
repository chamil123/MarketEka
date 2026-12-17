import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDateTime } from "@/i18n/format";
import { audit } from "@/lib/a11y/audit";
import { colomboInput, colomboInstant, PostLater } from "./PostLater";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

const DRAFT = "01M8DRAFT00000000000000000";

function render(locale: (typeof LOCALES)[number], schedule: { at: string | null; failed: { code: string; message: string } | null }) {
  const t = getDictionary(locale);
  return renderToStaticMarkup(<PostLater locale={locale} draftId={DRAFT} schedule={schedule} t={{ ...t.post.check, network: t.errors.network, unknown: t.errors.unknown }} />);
}

describe("posting later (K-5-07)", () => {
  it("reads a time typed on the form as Sri Lanka time, and shows an instant that way", () => {
    expect(colomboInstant("2026-12-20T09:30")).toBe("2026-12-20T09:30:00+05:30");
    expect(colomboInput(new Date("2026-12-20T04:00:00Z"))).toBe("2026-12-20T09:30");
    // Late in the UTC day is the next day in Sri Lanka.
    expect(colomboInput(new Date("2026-12-20T20:00:00Z"))).toBe("2026-12-21T01:30");
  });

  it("offers it, says when a chosen time is, and why a time failed, in every language", () => {
    for (const locale of LOCALES) {
      const c = getDictionary(locale).post.check;
      const none = render(locale, { at: null, failed: null });
      expect(none).toContain(c.later);
      expect(audit(none)).toEqual([]);

      const at = "2026-12-20T04:00:00Z";
      const chosen = render(locale, { at, failed: null });
      expect(chosen).toContain(fill(c.scheduled, { date: formatDateTime(at, locale) }));
      expect(chosen).toContain(c.laterCancel);
      expect(chosen).not.toContain(`>${c.later}<`);
      expect(audit(chosen)).toEqual([]);

      const failed = render(locale, { at: null, failed: { code: "duplicate_listing", message: "It repeats another ad." } });
      expect(failed).toContain(c.laterFailed);
      expect(failed).toContain("It repeats another ad.");
      expect(audit(failed)).toEqual([]);
    }
  });

  it("has every posting-later text in every language", () => {
    const keys = Object.keys(getDictionary("en").post.check).sort();
    for (const locale of ["si", "ta"] as const) expect(Object.keys(getDictionary(locale).post.check).sort()).toEqual(keys);
  });
});
