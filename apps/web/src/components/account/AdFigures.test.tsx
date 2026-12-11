import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { LOCALES } from "@/i18n/config";
import { reportView } from "@/lib/ads/views";
import type { MyListing } from "@/lib/api/posting";
import { AdFigures } from "./AdFigures";

const stats: MyListing["stats"] = {
  views: 1312,
  reveals: 6,
  whatsapp: 2,
  chats: 3,
  saves: 14,
  days: [
    { date: "2026-11-30", views: 0 },
    { date: "2026-12-01", views: 4 },
    { date: "2026-12-02", views: 10 },
    { date: "2026-12-03", views: 2 },
    { date: "2026-12-04", views: 0 },
    { date: "2026-12-05", views: 7 },
    { date: "2026-12-06", views: 1 },
  ],
};

describe("an ad's figures for its seller (K-4-16)", () => {
  it("shows each figure with its word, and the week's views as bars read out as numbers", () => {
    const t = getDictionary("en").account.myAds.figures;
    const html = renderToStaticMarkup(<AdFigures stats={stats} t={t} />);

    for (const word of [t.views, t.reveals, t.whatsapp, t.chats, t.saves]) expect(html).toContain(`<dt class="text-muted">${word}</dt>`);
    expect(html).toContain(">1,312</dd>");
    expect(html).toContain(">14</dd>");
    expect(html).toContain('role="img"');
    expect(html).toContain("0, 4, 10, 2, 0, 7, 1");
    expect(html.match(/<rect /g)).toHaveLength(7);
    expect(html).not.toContain(t.note);
  });

  it("explains what is counted on the ad's own page", () => {
    const t = getDictionary("en").account.myAds.figures;
    expect(renderToStaticMarkup(<AdFigures stats={stats} t={t} detailed />)).toContain(t.note);
  });

  it("has its words in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale).account.myAds.figures;
      for (const text of Object.values(t)) expect(text.trim()).not.toBe("");
      expect(t.weekLabel).toContain("{counts}");
    }
  });
});

describe("reporting a view of an ad's page (K-4-16)", () => {
  const id = "01JAAAAAAAAAAAAAAAAAAAAAAA";

  it("tells the API which ad was shown", async () => {
    const POST = vi.fn().mockResolvedValue({ response: new Response(null, { status: 204 }) });
    await reportView({ POST } as unknown as Parameters<typeof reportView>[0], id);
    expect(POST).toHaveBeenCalledWith("/ads/{id}/view", { params: { path: { id } } });
  });

  it("lets the page carry on when there is no connection", async () => {
    const POST = vi.fn().mockRejectedValue(new TypeError("Failed to fetch"));
    await expect(reportView({ POST } as unknown as Parameters<typeof reportView>[0], id)).resolves.toBeUndefined();
  });
});
