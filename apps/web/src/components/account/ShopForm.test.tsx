import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { audit } from "@/lib/a11y/audit";
import { ShopForm, type ShopSettings } from "./ShopForm";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: () => undefined }) }));

const shop: ShopSettings = {
  about: "Reconditioned cars since 1998.",
  about_lang: "en",
  logo: null,
  hours: { mon: { opens: "08:30", closes: "17:30" }, tue: null, wed: null, thu: null, fri: null, sat: { opens: "09:00", closes: "24:00" }, sun: null },
  branches: [{ name: "Head office", city: { slug: "angulana", name: "Angulana" }, district: { slug: "colombo", name: "Colombo" }, address: "12 Galle Road" }],
  whatsapp_phone_id: 7,
  phones: [{ id: 7, number: "077 123 4567" }],
  path: "/shop/01M8SELLER0000000000000000",
  logo_max_mb: 2,
  about_max: 1000,
  max_branches: 20,
};

function form(locale: (typeof LOCALES)[number], value: ShopSettings = shop) {
  const t = getDictionary(locale);
  return renderToStaticMarkup(
    <ShopForm locale={locale} shop={value} districts={[{ slug: "colombo", name: "Colombo" }]} t={{ ...t.account.business.shop, days: t.shop.days, network: t.errors.network, unknown: t.errors.unknown }} />,
  );
}

describe("the shop page's form (K-5-03)", () => {
  it("fills in what is saved, with labelled fields, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const s = t.account.business.shop;
      const html = form(locale);

      expect(html).toContain(s.about);
      expect(html).toContain("Reconditioned cars since 1998.");
      expect(html).toContain(fill(s.openOn, { day: t.shop.days.mon }));
      expect(html).toContain(fill(s.branch, { number: 1 }));
      expect(html).toContain('value="Head office"');
      expect(html).toContain('<option value="angulana" selected="">Angulana</option>');
      expect(html).toContain('<option value="7" selected="">077 123 4567</option>');
      expect(html).toContain(fill(s.logoHint, { mb: 2 }));
      expect(audit(html)).toEqual([]);
    }
  });

  it("keeps a midnight closing time, and offers no more branches at the limit", () => {
    const html = form("en", { ...shop, max_branches: 1 });

    expect(html).toContain('<option value="24:00" selected="">');
    expect(html).not.toContain(getDictionary("en").account.business.shop.addBranch);
  });
});
