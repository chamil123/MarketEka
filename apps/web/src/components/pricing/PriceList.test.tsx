import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import type { Prices, Pricing } from "@/lib/api/pricing";
import { PriceList } from "./PriceList";

const pricing: Pricing = { free: true, currency: "LKR", lifetime_days: 60, exceptions: [{ days: 30, categories: ["House rentals", "Room rentals"] }], notice_days: 30 };

describe("the price page (K-2-23)", () => {
  it("says everything is free, how long ads run, and that prices are published here first", () => {
    const t = getDictionary("en");
    const markup = renderToStaticMarkup(<PriceList pricing={pricing} locale="en" t={t} />);

    expect(markup).toContain(t.pricing.intro);
    for (const item of Object.values(t.pricing.free)) expect(markup).toContain(item);
    expect(markup).toContain("An ad runs for 60 days.");
    expect(markup).toContain("In these categories, ads run for 30 days: House rentals and Room rentals.");
    expect(markup).toContain("at least 30 days before anyone pays it");
    expect(markup).toContain('href="/en/help/posting"');
    expect(audit(markup)).toEqual([]);
  });

  it("still says what never changes when the API does not answer, in every language", () => {
    for (const lang of ["si", "ta"] as const) {
      const t = getDictionary(lang);
      const markup = renderToStaticMarkup(<PriceList pricing={null} locale={lang} t={t} />);
      expect(markup).toContain(t.pricing.intro);
      expect(markup).toContain(t.pricing.error);
      expect(markup).not.toContain("{days}");
      expect(audit(markup)).toEqual([]);
    }
  });

  it("lists what Marketeka sells, each price for every ad or a category, and a new one with the day it starts (K-6-01, BR9)", () => {
    const prices: Prices = {
      currency: "LKR",
      notice_days: 30,
      products: [
        {
          code: "bump",
          kind: "boost",
          placement: "bump",
          plan: null,
          days: null,
          name: "Bump",
          description: "Puts your ad back at the top of the newest ads, once.",
          prices: [{ category: null, amount_minor: 30_000, starts_at: "2026-12-09T18:30:00Z", current: true }],
        },
        {
          code: "plan_pro_1m",
          kind: "plan",
          placement: null,
          plan: "pro",
          days: 30,
          name: "Business Pro, 1 month",
          description: "The Business Pro plan for 30 days, paid in advance. It does not renew by itself.",
          prices: [{ category: { id: 1, name: "Vehicles" }, amount_minor: 900_000, starts_at: "2027-01-09T18:30:00Z", current: false }],
        },
      ],
    };
    const t = getDictionary("en");
    const markup = renderToStaticMarkup(<PriceList pricing={pricing} prices={prices} locale="en" t={t} />);

    expect(markup).toContain("at least 30 days before anyone pays it. You always see the price before you pay");
    expect(markup).not.toContain("There are none yet.");
    expect(markup).toContain(`<h3 class="font-semibold">${t.pricing.boosts}</h3>`);
    expect(markup).toContain(`<h3 class="font-semibold">${t.pricing.plans}</h3>`);
    expect(markup).toContain("Business Pro, 1 month");
    expect(markup).toContain('<span class="font-semibold">Rs. 300</span> · every ad</li>');
    expect(markup).toContain('<span class="font-semibold">Rs. 9,000</span> · Vehicles · from 10 Jan 2027</li>');
    expect(markup).toContain(`href="/en/help/payments"`);
    expect(audit(markup)).toEqual([]);

    // Nothing priced: the promise only.
    expect(renderToStaticMarkup(<PriceList pricing={pricing} prices={{ ...prices, products: [] }} locale="en" t={t} />)).toContain("There are none yet.");
    expect(renderToStaticMarkup(<PriceList pricing={pricing} prices={{ ...prices, products: [] }} locale="en" t={t} />)).not.toContain("/help/payments");
  });
});
