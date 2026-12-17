import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES, type Locale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate, formatPrice } from "@/i18n/format";
import { audit } from "@/lib/a11y/audit";
import type { BoostOffer, MemberInvoice, MemberOrder, PlanOffer } from "@/lib/api/orders";
import { BoostCheckout, totalsFor } from "./BoostCheckout";
import { InvoiceView } from "./InvoiceView";
import { OrderList, OrderView } from "./OrderView";
import { PlanCheckout } from "./PlanCheckout";

// Rendered outside the app: a stand-in for Next.js's router.
vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

const NOW = Date.parse("2026-12-11T04:30:00Z");

const offer: BoostOffer = {
  ad: { id: "01M8FZX2RVG0TVW4JPENH73C27", title: "Toyota Axio 2017", live: true, bumped_at: null, top_until: null, urgent_until: null, featured_until: null },
  boosts: [
    { product: "bump", name: "Bump", description: "Back to the top of the list, once.", days: null, price: { amount_minor: 30000, currency: "LKR" }, credits: 2, starts_at: "2026-12-11T04:30:00Z" },
    { product: "top_7d", name: "Top ad, 7 days", description: "Shown above the other ads.", days: 7, price: { amount_minor: 150000, currency: "LKR" }, credits: 0, starts_at: "2026-12-14T02:00:00Z" },
    { product: "featured_7d", name: "Featured, 7 days", description: "On the home page.", days: 7, price: null, credits: 1, starts_at: "2026-12-11T04:30:00Z" },
  ],
  payments_open: true,
  promo_codes: true,
};

const order: MemberOrder = {
  id: "01M8ORDER00000000000000000",
  status: "paid",
  offer: "promo_code",
  promo_code: "LAUNCH50",
  subtotal_minor: 150000,
  discount_minor: 75000,
  total_minor: 75000,
  currency: "LKR",
  created_at: "2026-12-11T04:30:00Z",
  paid_at: "2026-12-11T04:32:00Z",
  cancelled_at: null,
  items: [{ product: "top_7d", name: "Top ad, 7 days", ad: { id: offer.ad.id, title: "Toyota Axio 2017" }, starts_at: "2026-12-11T04:32:00Z", ends_at: "2026-12-18T04:32:00Z", state: "active", refund_on: null }],
  can_pay: false,
  bank_transfer: null,
  refunded_minor: 0,
  invoice: { number: "INV-2026-000001", issued_at: "2026-12-11T04:32:00Z" },
  credit_notes: [],
};

const invoice: MemberInvoice = {
  number: "INV-2026-000001",
  kind: "invoice",
  corrects: null,
  order: order.id,
  issued_at: "2026-12-11T04:32:00Z",
  seller: { name: "Marketeka", address: "Colombo 03", tax_no: null },
  buyer: { name: "Nimal Perera", tax_no: null },
  lines: [{ product: "top_7d", name: "Top ad, 7 days", name_as_issued: "Top ad, 7 days", quantity: 1, unit_price_minor: 150000, amount_minor: 150000, starts_at: "2026-12-11T04:32:00Z", ends_at: "2026-12-18T04:32:00Z" }],
  tax_lines: [],
  subtotal_minor: 150000,
  discount_minor: 75000,
  tax_minor: 0,
  total_minor: 75000,
  currency: "LKR",
  paid_with: "VISA",
};

/** Text as React writes it into markup. */
const escape = (value: string) => value.replaceAll("&", "&amp;").replaceAll("'", "&#x27;").replaceAll('"', "&quot;");

const text = (locale: Locale) => {
  const t = getDictionary(locale);
  return { ...t.checkout, network: t.errors.network, unknown: t.errors.unknown };
};

describe("buying a boost (K-6-07, K-6-10)", () => {
  it("lists the boosts with their prices, chooses none for the member, and passes the audit in every language", () => {
    for (const locale of LOCALES) {
      const t = text(locale);
      const html = renderToStaticMarkup(<BoostCheckout locale={locale} offer={offer} now={NOW} t={t} />);

      expect(html).toContain(`<legend class="mb-1 font-semibold">${t.choose}</legend>`);
      expect(html.match(/type="radio"/g)).toHaveLength(3);
      expect(html).not.toMatch(/checked=""/);
      expect(html).toContain(formatPrice(30000, locale));
      expect(html).toContain(formatPrice(150000, locale));
      expect(html).toContain(fill(t.credits, { count: 2 }));
      expect(html).toContain(t.once);
      expect(html).toContain(escape(t.gatewayNote));
      expect(html).toContain(`href="/${locale}/help/payments"`);
      expect(html).toMatch(new RegExp(`<button type="button" disabled=""[^>]*>${t.choose}</button>`));
      expect(audit(html)).toEqual([]);
    }
  });

  it("offers a boost not sold in the category only as a free one, and says when a boost starts later", () => {
    const t = text("en");
    const html = renderToStaticMarkup(<BoostCheckout locale="en" offer={offer} now={NOW} t={t} />);

    expect(html).toContain(t.notSold);
    expect(html).toContain(fill(t.credits, { count: 1 }));
    expect(html).not.toMatch(/name="boost"[^>]*disabled=""/);
    expect(html).toContain("Starts 14 Dec 2026");
    expect(html.match(/Starts /g)).toHaveLength(1);
  });

  it("says what is paid: the price, a checked code, or nothing with a free boost", () => {
    const [bump, top, featured] = offer.boosts;
    const quote = { product: "top_7d", code: "LAUNCH50", subtotal_minor: 150000, discount_minor: 75000, total_minor: 75000, currency: "LKR" };

    expect(totalsFor(null, false, null)).toBeNull();
    expect(totalsFor(top, false, null)).toEqual({ subtotal: 150000, discount: 0, total: 150000, currency: "LKR" });
    expect(totalsFor(top, false, quote)).toEqual({ subtotal: 150000, discount: 75000, total: 75000, currency: "LKR" });
    expect(totalsFor(bump, false, quote)).toEqual({ subtotal: 30000, discount: 0, total: 30000, currency: "LKR" });
    expect(totalsFor(bump, true, null)).toEqual({ subtotal: 30000, discount: 30000, total: 0, currency: "LKR" });
    expect(totalsFor(featured, false, null)).toBeNull();
    expect(totalsFor(featured, true, null)).toEqual({ subtotal: 0, discount: 0, total: 0, currency: "LKR" });
  });

  it("has every checkout text in every language", () => {
    const keys = (value: object): string[] => Object.entries(value).flatMap(([key, child]) => (typeof child === "object" ? keys(child).map((k) => `${key}.${k}`) : [key]));
    const english = keys(getDictionary("en").checkout).sort();
    for (const locale of ["si", "ta"] as const) expect(keys(getDictionary(locale).checkout).sort()).toEqual(english);
  });
});

describe("the member's orders (K-6-07)", () => {
  it("shows a paid order with what it bought, the code's discount and its invoice", () => {
    for (const locale of LOCALES) {
      const t = text(locale);
      const html = renderToStaticMarkup(<OrderView locale={locale} order={order} left={false} t={t} />);

      expect(html).toContain(t.order.statuses.paid);
      expect(html).toContain(fill(t.order.ad, { title: "Toyota Axio 2017" }));
      expect(html).toContain(fill(t.order.offers.promo_code, { code: "LAUNCH50" }));
      expect(html).toContain(`href="/${locale}/account/invoices/INV-2026-000001"`);
      expect(html).not.toContain(t.order.payNow);
      expect(audit(html)).toEqual([]);
    }
  });

  it("offers to pay again after the member left the gateway's page, and says nothing was paid", () => {
    const t = text("en");
    const waiting = { ...order, status: "pending" as const, paid_at: null, can_pay: true, invoice: null };
    const left = renderToStaticMarkup(<OrderView locale="en" order={waiting} left t={t} />);

    expect(left).toContain(t.order.left);
    expect(left).toContain(`>${t.order.payNow}</button>`);
    expect(audit(left)).toEqual([]);

    const back = renderToStaticMarkup(<OrderView locale="en" order={waiting} left={false} t={t} />);
    expect(back).toContain(t.order.waiting);
    expect(back).not.toContain(t.order.left);
  });

  it("says a free boost was used, and lists orders with their totals", () => {
    const t = text("si");
    const free = { ...order, offer: "credit" as const, promo_code: null, discount_minor: 30000, subtotal_minor: 30000, total_minor: 0 };

    expect(renderToStaticMarkup(<OrderView locale="si" order={free} left={false} t={t} />)).toContain(t.order.offers.credit);
    const list = renderToStaticMarkup(<OrderList locale="si" orders={[order, free]} t={t} />);
    expect(list).toContain(`href="/si/account/orders/${order.id}"`);
    expect(list).toContain(formatPrice(75000, "si"));
    expect(list).toContain(t.free);
    expect(audit(list)).toEqual([]);
  });

  it("says when a boost waits for its ad, what was given back, and links each credit note (K-6-08)", () => {
    for (const locale of LOCALES) {
      const t = text(locale);
      const item = order.items[0]!;
      const waiting = { ...order, items: [{ ...item, state: "waiting" as const, refund_on: "2027-01-10T04:32:00Z" }] };
      const html = renderToStaticMarkup(<OrderView locale={locale} order={waiting} left={false} t={t} />);
      expect(html).toContain(escape(fill(t.order.boostWaiting, { date: formatDate("2027-01-10T04:32:00Z", locale) })));

      const part = {
        ...order,
        refunded_minor: 50000,
        items: [{ ...item, state: "refunded" as const }],
        credit_notes: [
          { number: "CN-2026-000001", issued_at: "2026-12-12T04:32:00Z" },
          { number: "CN-2026-000002", issued_at: "2026-12-13T04:32:00Z" },
        ],
      };
      const given = renderToStaticMarkup(<OrderView locale={locale} order={part} left={false} t={t} />);
      expect(given).toContain(escape(fill(t.order.partRefunded, { amount: formatPrice(50000, locale) })));
      expect(given).toContain(escape(t.order.boostRefunded));
      expect(given).toContain(`href="/${locale}/account/invoices/CN-2026-000001"`);
      expect(given).toContain(`href="/${locale}/account/invoices/CN-2026-000002"`);
      expect(audit(given)).toEqual([]);
    }
  });
});

describe("invoices and credit notes (K-6-05)", () => {
  it("shows the invoice as issued, ready to print, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale).checkout;
      const html = renderToStaticMarkup(<InvoiceView locale={locale} invoice={invoice} t={t} />);

      expect(html).toContain(fill(t.invoice.title, { number: "INV-2026-000001" }));
      expect(html).toContain("Nimal Perera");
      expect(html).toContain(formatPrice(150000, locale, "LKR", true));
      expect(html).toContain(formatPrice(75000, locale, "LKR", true));
      expect(html).toContain(fill(t.invoice.paidWith, { method: "VISA" }));
      expect(html).toContain(`>${t.invoice.print}</button>`);
      expect(html).toContain(`href="/${locale}/account/invoices/INV-2026-000001/pdf"`);
      expect(html).toContain(t.invoice.pdf);
      expect(html).toContain(t.invoice.note);
      expect(audit(html)).toEqual([]);
    }
  });

  it("names the invoice a credit note corrects, and shows any tax", () => {
    const t = getDictionary("en").checkout;
    const credit = { ...invoice, number: "CN-2026-000001", kind: "credit_note" as const, corrects: "INV-2026-000001", tax_lines: [{ name: "VAT", rate_percent: 18, amount_minor: 13500 }], paid_with: null };
    const html = renderToStaticMarkup(<InvoiceView locale="en" invoice={credit} t={t} />);

    expect(html).toContain(fill(t.invoice.creditTitle, { number: "CN-2026-000001" }));
    expect(html).toContain(fill(t.invoice.corrects, { number: "INV-2026-000001" }));
    expect(html).toContain("VAT at 18%");
    expect(html).not.toContain("Paid with");
  });
});

describe("buying a business plan (K-6-09)", () => {
  const plans: PlanOffer = {
    business: { name: "Lanka Motors" },
    plan: { code: "pro", name: "Business Pro", until: "2027-12-11T04:30:00Z", booked_until: null },
    plans: [
      { product: "plan_plus_1m", name: "Business Plus, 1 month", description: "More ads and statistics.", plan: "plus", days: 30, price: { amount_minor: 450000, currency: "LKR" } },
      { product: "plan_pro_12m", name: "Business Pro, 12 months", description: "Everything, for a year.", plan: "pro", days: 365, price: { amount_minor: 9000000, currency: "LKR" } },
    ],
    starts_at: "2027-12-11T04:30:00Z",
    payments_open: true,
    bank_transfer: false,
    promo_codes: false,
  };

  it("lists the plans with their prices and days, chooses none, and says when a new one starts, in every language", () => {
    for (const locale of LOCALES) {
      const t = text(locale);
      const html = renderToStaticMarkup(<PlanCheckout locale={locale} offer={plans} now={NOW} t={t} />);

      expect(html.match(/type="radio"/g)).toHaveLength(2);
      expect(html).not.toMatch(/checked=""/);
      expect(html).toContain(formatPrice(450000, locale));
      expect(html).toContain(escape(fill(t.plan.days, { days: 365 })));
      expect(html).toContain(escape(fill(t.plan.starts, { date: formatDate("2027-12-11T04:30:00Z", locale) })));
      expect(html).toContain(escape(t.plan.once));
      expect(html).not.toContain('id="plan-code"');
      expect(html).toContain(`href="/${locale}/help/payments"`);
      expect(audit(html)).toEqual([]);
    }
  });

  it("asks how to pay only while bank transfers are open, chooses neither way, and still works without a gateway (K-6-13)", () => {
    for (const locale of LOCALES) {
      const t = text(locale);
      expect(renderToStaticMarkup(<PlanCheckout locale={locale} offer={plans} now={NOW} t={t} />)).not.toContain('name="pay-by"');

      const both = renderToStaticMarkup(<PlanCheckout locale={locale} offer={{ ...plans, bank_transfer: true }} now={NOW} t={t} />);
      expect(both.match(/name="pay-by"/g)).toHaveLength(2);
      expect(both).not.toMatch(/checked=""/);
      expect(both).toContain(escape(t.bank.online));
      expect(both).toContain(escape(t.bank.transferHint));
      expect(audit(both)).toEqual([]);

      // No gateway yet: the bank transfer is the one way, and the page does not say payments are closed.
      const bankOnly = renderToStaticMarkup(<PlanCheckout locale={locale} offer={{ ...plans, payments_open: false, bank_transfer: true }} now={NOW} t={t} />);
      expect(bankOnly.match(/name="pay-by"/g)).toHaveLength(1);
      expect(bankOnly).not.toContain(escape(t.plan.paymentsClosed));
      expect(audit(bankOnly)).toEqual([]);
    }
  });

  it("shows our account, the reference and the last day on an order that waits for a bank transfer (K-6-13)", () => {
    const transfer = {
      bank: "Test Bank",
      branch: "Colombo 03",
      account_name: "Marketeka (Pvt) Ltd",
      account_number: "001234567890",
      reference: "MK7F3K9Q2D",
      amount_minor: 450000,
      currency: "LKR",
      pay_until: "2026-12-18T04:30:00Z",
      confirm_days: 2,
    };
    const item = { product: "plan_plus_1m", name: "Business Plus, 1 month", ad: null, starts_at: "2026-12-11T04:30:00Z", ends_at: "2027-01-10T04:30:00Z", state: null, refund_on: null };
    const waiting: MemberOrder = { ...order, status: "pending", offer: null, promo_code: null, discount_minor: 0, subtotal_minor: 450000, total_minor: 450000, paid_at: null, invoice: null, items: [item], bank_transfer: transfer };

    for (const locale of LOCALES) {
      const t = text(locale);
      const html = renderToStaticMarkup(<OrderView locale={locale} order={waiting} left={false} t={t} />);
      expect(html).toContain("MK7F3K9Q2D");
      expect(html).toContain("001234567890");
      expect(html).toContain("Marketeka (Pvt) Ltd");
      expect(html).toContain(escape(fill(t.bank.steps, { amount: formatPrice(450000, locale), days: 2 })));
      expect(html).toContain(escape(fill(t.bank.until, { date: formatDate("2026-12-18T04:30:00Z", locale) })));
      // BR11 on the page itself: money goes only to the account shown here.
      expect(html).toContain(escape(t.bank.safety));
      // Nothing to wait for on a gateway, and no "Pay now".
      expect(html).not.toContain(escape(t.order.waiting));
      expect(html).not.toContain(escape(t.order.payNow));
      expect(audit(html)).toEqual([]);
    }

    // Paid or closed: the account is no longer shown.
    const paid = renderToStaticMarkup(<OrderView locale="en" order={{ ...waiting, status: "paid", paid_at: "2026-12-12T04:30:00Z", bank_transfer: null }} left={false} t={text("en")} />);
    expect(paid).not.toContain("001234567890");
  });

  it("starts at once when nothing is booked, and says when none is on sale", () => {
    const t = text("en");
    expect(renderToStaticMarkup(<PlanCheckout locale="en" offer={{ ...plans, starts_at: "2026-12-11T04:30:00Z" }} now={NOW} t={t} />)).toContain(t.plan.startsNow);
    expect(renderToStaticMarkup(<PlanCheckout locale="en" offer={{ ...plans, plans: [] }} now={NOW} t={t} />)).toContain(t.plan.none);
  });
});
