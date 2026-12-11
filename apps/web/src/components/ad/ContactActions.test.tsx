import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { ContactSafety } from "./ContactActions";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

describe("the line under the contact bar (K-4-04)", () => {
  it("says nothing until a number or WhatsApp is shown", () => {
    expect(renderToStaticMarkup(<ContactSafety phone={false} whatsapp={false} t={getDictionary("en").ad} />)).toBe("");
  });

  it("warns about paying first once a number is shown", () => {
    const t = getDictionary("si").ad;
    expect(renderToStaticMarkup(<ContactSafety phone whatsapp={false} t={t} />)).toContain(t.callSafety);
  });

  it("says, once WhatsApp is open to them, that Marketeka cannot warn them there, in their language", () => {
    for (const locale of ["en", "si", "ta"] as const) {
      const t = getDictionary(locale).ad;
      const markup = renderToStaticMarkup(<ContactSafety phone whatsapp t={t} />);
      expect(markup).toContain(t.whatsappSafety);
      expect(markup).not.toContain(t.callSafety);
    }
    expect(getDictionary("en").ad.whatsappSafety).toMatch(/outside Marketeka.*never pay.*never share a code/i);
  });
});
