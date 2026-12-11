import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { PhoneList, RemoveEmail } from "./SignInMethods";

// Rendered outside the app: a stand-in for Next.js's router.
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

function texts(locale: (typeof LOCALES)[number]) {
  const t = getDictionary(locale);
  const errors = { network: t.errors.network, unknown: t.errors.unknown };
  const verify = { ...t.account.data.verify, neverShare: t.signIn.neverShare, ...errors };
  return {
    phones: { ...t.account.phones, ...errors, verify, add: { ...t.post.place, neverShare: t.signIn.neverShare, phoneInvalid: t.signIn.phoneInvalid, ...errors, verify } },
    email: { ...t.account.emailSection, ...errors, verify },
  };
}

const phones = [
  { number: "077 123 4567", primary: true, verified_at: "2026-11-01T04:00:00Z" },
  { number: "071 555 1234", primary: false, verified_at: "2026-12-01T04:00:00Z" },
];

describe("the member's ways in (security review, 9 Dec 2026)", () => {
  it("lists each number with a way to remove it, marks the main one, and offers to add one, in every language", () => {
    for (const locale of LOCALES) {
      const { phones: t } = texts(locale);
      const html = renderToStaticMarkup(<PhoneList locale={locale} phones={phones} t={t} />);
      expect(html).toContain("077 123 4567");
      expect(html).toContain("071 555 1234");
      expect(html.match(new RegExp(`>${t.main}<`, "g"))).toHaveLength(1);
      expect(html.match(new RegExp(`>${t.remove}<`, "g"))).toHaveLength(2);
      expect(html).toContain(t.add.addNumber);
    }
  });

  it("asks before removing: nothing is removed by the first tap", () => {
    const { phones: t } = texts("en");
    const html = renderToStaticMarkup(<PhoneList locale="en" phones={phones} t={t} />);
    // The question and its confirm button appear only after "Remove" is tapped.
    expect(html).not.toContain(t.removeConfirm);
    expect(t.removeQuestion).toContain("{phone}");
  });

  it("says when there is no number yet", () => {
    const { phones: t } = texts("si");
    expect(renderToStaticMarkup(<PhoneList locale="si" phones={[]} t={t} />)).toContain(t.none);
  });

  it("offers to remove the email address, and says what goes with it", () => {
    for (const locale of LOCALES) {
      const { email: t } = texts(locale);
      expect(renderToStaticMarkup(<RemoveEmail locale={locale} email="nimal@example.com" t={t} />)).toContain(t.remove);
      expect(t.removeQuestion).toContain("{email}");
      expect(t.removeQuestion).toContain("Google");
    }
  });
});
