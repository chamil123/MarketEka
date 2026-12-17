import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES, type Locale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { audit } from "@/lib/a11y/audit";
import { templateCsv, type ImportColumn, type ImportJob } from "@/lib/api/imports";
import { describe as describeColumn, ImportResult, StockImport, type StockImportText } from "./StockImport";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: () => undefined, push: () => undefined }) }));

const text = (locale: Locale): StockImportText => {
  const t = getDictionary(locale);
  return { ...t.account.business.imports, adTypes: t.post.adTypes, network: t.errors.network, unknown: t.errors.unknown };
};

const checked: ImportJob = {
  id: "01M8IMP0RT0000000000000000",
  file_name: "stock.csv",
  format: "csv",
  category: { slug: "cars", path: ["Vehicles", "Cars"] },
  ad_type: "sell",
  status: "checked",
  total: 2,
  ready: 1,
  failed: 1,
  created: 0,
  ignored_columns: ["Stock no"],
  uploaded_at: "2026-12-14T06:00:00Z",
  imported_at: null,
  rows: [
    { line: 2, title: "Toyota Axio 2017", ok: true, errors: [], draft: null },
    { line: 3, title: "කන්ද උඩ නිවාසය", ok: false, errors: [{ column: "year_made", label: "Year of manufacture", message: "Enter a year from 1950." }], draft: null },
  ],
};

const imported: ImportJob = { ...checked, status: "imported", created: 1, imported_at: "2026-12-14T06:05:00Z", rows: [{ ...checked.rows![0], draft: "01M8DRAFT00000000000000000" }, checked.rows![1]] };

const columns: ImportColumn[] = [
  { key: "title", label: "Title", required: true, kind: "text", choices: [], more_choices: 0, units: [] },
  { key: "fuel", label: "Fuel type, \"main\"", required: false, kind: "choice", choices: ["Petrol", "Diesel"], more_choices: 4, units: [] },
  { key: "land_size", label: "Land size", required: false, kind: "number", choices: [], more_choices: 0, units: ["perches", "acres"] },
];

describe("stock file (K-5-06)", () => {
  it("passes the accessibility audit in every language: the steps, a checked file and one whose drafts were made", () => {
    for (const locale of LOCALES) {
      const t = text(locale);
      expect(audit(renderToStaticMarkup(<StockImport categories={[{ slug: "cars", name: "Vehicles › Cars", adTypes: ["sell", "wanted"] }]} locale={locale} t={t} />))).toEqual([]);
      expect(audit(renderToStaticMarkup(<ImportResult job={checked} locale={locale} t={t} onAgain={() => undefined} />))).toEqual([]);
      expect(audit(renderToStaticMarkup(<ImportResult job={imported} locale={locale} t={t} />))).toEqual([]);
    }
  });

  it("shows each row with what to fix, and offers to make the drafts of the right ones", () => {
    const t = text("en");
    const html = renderToStaticMarkup(<ImportResult job={checked} locale="en" t={t} onAgain={() => undefined} />);
    expect(html).toContain(fill(t.counts, { total: 2, ready: 1, failed: 1 }));
    expect(html).toContain(fill(t.make, { count: 1 }));
    expect(html).toContain("Year of manufacture");
    expect(html).toContain("Enter a year from 1950.");
    expect(html).toContain(fill(t.ignored, { names: "Stock no" }));
    expect(html).toContain(t.fixNote);
  });

  it("links each draft made to its photo step", () => {
    const t = text("si");
    const html = renderToStaticMarkup(<ImportResult job={imported} locale="si" t={t} />);
    expect(html).toContain('href="/si/post/01M8DRAFT00000000000000000/photos"');
    expect(html).toContain(fill(t.made, { count: 1 }));
    expect(html).not.toContain(fill(t.make, { count: 1 }));
  });

  it("says what a column holds, and writes a template Excel opens in any language", () => {
    const t = text("en");
    expect(describeColumn(columns[1], t)).toBe(fill(t.kinds.choice, { choices: `Petrol, Diesel ${fill(t.more, { count: 4 })}` }));
    expect(describeColumn(columns[2], t)).toBe(`${t.kinds.number}. ${fill(t.units, { units: "perches, acres" })}`);
    expect(templateCsv(columns, "required")).toBe('\uFEFFtitle,fuel,land_size\r\nTitle (required),"Fuel type, ""main""",Land size\r\n');
  });
});
