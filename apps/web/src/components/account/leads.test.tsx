import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { audit } from "@/lib/a11y/audit";
import { leadFilters, type Lead, type LeadFilters, type LeadsAnswer, type LeadsPage } from "@/lib/api/business";
import { LeadsOverview, LeadsScreen, leadsHref, responseTime } from "./LeadsArea";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: () => undefined, push: () => undefined }) }));

const now = new Date("2026-12-13T06:00:00Z");
const OWNER = "01M8OWNER00000000000000000";
const AGENT = "01M8AGENT00000000000000000";

/** As React writes text into HTML. */
const escaped = (text: string) => text.replaceAll("'", "&#x27;");

const waiting: Lead = {
  id: "01M8LEAD000000000000000001",
  status: "new",
  ad: { id: "01M8AD000000000000000000AA", slug: "toyota-axio-2017", title: "Toyota Axio 2017", text_lang: "en", photo: "https://api.test/p1/thumb", shown: true, available: true },
  buyer: "Ruwan",
  seller: { id: OWNER, name: "Nimal Perera", you: true },
  assignee: null,
  sources: [
    { source: "chat", first_at: "2026-12-13T04:00:00Z", last_at: "2026-12-13T04:30:00Z" },
    { source: "phone", first_at: "2026-12-13T03:50:00Z", last_at: "2026-12-13T03:50:00Z" },
  ],
  started_at: "2026-12-13T03:50:00Z",
  last_activity_at: "2026-12-13T04:30:00Z",
  unanswered: true,
  waiting_minutes: 120,
  overdue: true,
  conversation: "01M8CONVERSATION0000000001",
  can_change_status: true,
};

const revealed: Lead = {
  ...waiting,
  id: "01M8LEAD000000000000000002",
  status: "contacted",
  ad: { ...waiting.ad!, id: "01M8AD000000000000000000BB", slug: "honda-fit-2014", title: "Honda Fit 2014", photo: null },
  buyer: null,
  seller: { id: AGENT, name: "Kamal Silva", you: false },
  assignee: { id: AGENT, name: "Kamal Silva", you: false },
  sources: [{ source: "whatsapp", first_at: "2026-12-12T10:00:00Z", last_at: "2026-12-12T10:00:00Z" }],
  unanswered: false,
  waiting_minutes: null,
  overdue: false,
  conversation: null,
};

const page: LeadsPage = {
  data: [waiting, revealed],
  meta: {
    page: 1,
    last_page: 2,
    total: 21,
    counts: { all: 21, new: 4, contacted: 15, closed: 2 },
    summary: { today: 7, unanswered: 2, overdue: 1, response_seconds: 1500, unanswered_minutes: 60 },
    can_assign: true,
    team: [
      { id: OWNER, name: "Nimal Perera", role: "owner", role_label: "Owner", you: true },
      { id: AGENT, name: "Kamal Silva", role: "agent", role_label: "Agent", you: false },
    ],
  },
};

const agentPage: LeadsPage = {
  data: [{ ...revealed, seller: { ...revealed.seller!, you: true }, assignee: null, can_change_status: true }],
  meta: { ...page.meta, last_page: 1, total: 1, can_assign: false, team: [] },
};

function render(answer: LeadsAnswer, locale: (typeof LOCALES)[number] = "en", filters: LeadFilters = {}) {
  return renderToStaticMarkup(<LeadsScreen answer={answer} filters={filters} locale={locale} t={getDictionary(locale)} now={now} />);
}

describe("the lead inbox (K-5-04)", () => {
  it("passes the accessibility audit in every language, for the owner and for an agent", () => {
    for (const locale of LOCALES) {
      expect(audit(render({ status: "ok", leads: page }, locale))).toEqual([]);
      expect(audit(render({ status: "ok", leads: agentPage }, locale, { assignee: "mine" }))).toEqual([]);
      expect(audit(render({ status: "ok", leads: { ...page, data: [] } }, locale, { status: "closed" }))).toEqual([]);
      for (const status of ["guest", "none", "notVerified", "closed", "unavailable"] as const) expect(audit(render({ status }, locale))).toEqual([]);
    }
  });

  it("shows each lead: the buyer by name, the ad, how they got in touch in words, the wait, and who answers", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale).account.business.leads;
      const markup = render({ status: "ok", leads: page }, locale);

      expect(markup).toContain(">Ruwan</span>");
      // A buyer who gave no name, never their number.
      expect(markup).toContain(t.member);
      expect(markup).toContain('href="/' + locale + '/ad/toyota-axio-2017-01M8AD000000000000000000AA"');
      for (const source of ["chat", "phone", "whatsapp"] as const) expect(markup).toContain(`<span>${t.sources[source]}</span>`);
      expect(markup).toContain(fill(t.late, { minutes: 60 }));
      expect(markup).toContain(t.statuses.new);
      expect(markup).toContain(t.yourAd);
      expect(markup).toContain(fill(t.adOf, { name: "Kamal Silva" }));
      expect(markup).toContain(fill(t.givenTo, { name: "Kamal Silva" }));
      // The chat opens from the lead; one seen only by number or WhatsApp has none yet.
      expect(markup).toContain(`href="/${locale}/messages/01M8CONVERSATION0000000001"`);
      expect(markup).toContain(t.noChat);
    }
  });

  it("gives the owner and managers the status and who answers, and an agent only the status", () => {
    const t = getDictionary("en").account.business.leads;
    const owner = render({ status: "ok", leads: page });
    expect(owner).toContain('id="lead-status-01M8LEAD000000000000000001"');
    expect(owner).toContain('id="lead-assignee-01M8LEAD000000000000000001"');
    expect(owner).toContain(`>${escaped(fill(t.assignOf, { name: "Ruwan" }))}</label>`);
    expect(owner).toContain("Nimal Perera (you) · Owner");
    expect(owner).toContain(`<option value="">${t.noOne}</option>`);
    // Nothing changed yet: no "Save".
    expect(owner).not.toContain(`>${t.save}</button>`);

    const agent = render({ status: "ok", leads: agentPage }, "en", { assignee: "mine" });
    expect(agent).toContain('id="lead-status-01M8LEAD000000000000000002"');
    expect(agent).not.toContain("lead-assignee-");
    expect(agent).toContain(t.agentNote);
    // An agent filters by "Me", not by "No one".
    expect(agent).toMatch(/aria-current="page"[^>]*href="\/en\/account\/business\/leads\?assignee=mine"/);
    expect(agent).not.toContain("assignee=unassigned");

    const readOnly = render({ status: "ok", leads: { ...agentPage, data: [{ ...agentPage.data[0], can_change_status: false }] } });
    expect(readOnly).not.toContain("lead-status-");
  });

  it("filters by status with counts, by how they got in touch and by who answers, keeping the other choices", () => {
    const t = getDictionary("en").account.business.leads;
    const markup = render({ status: "ok", leads: page }, "en", { source: "chat" });

    expect(markup).toMatch(/aria-current="page"[^>]*href="\/en\/account\/business\/leads\?source=chat">All 21<\/a>/);
    expect(markup).toContain(`href="/en/account/business/leads?source=chat&amp;status=contacted">${t.statuses.contacted} 15</a>`);
    expect(markup).toContain(`href="/en/account/business/leads?source=chat&amp;assignee=unassigned"`);
    expect(markup).toContain('href="/en/account/business/leads?source=chat&amp;page=2"');
    // An ad's leads, and the way back to all.
    expect(markup).toContain('href="/en/account/business/leads?ad=01M8AD000000000000000000AA"');
    const one = render({ status: "ok", leads: page }, "en", { ad: "01M8AD000000000000000000AA" });
    expect(one).toContain(t.onlyAd);
    expect(one).toContain(`href="/en/account/business/leads">${t.allAds}</a>`);
  });

  it("says what to do when there are no leads, or none match", () => {
    const t = getDictionary("si").account.business.leads;
    expect(render({ status: "ok", leads: { ...page, data: [] } }, "si")).toContain(t.empty);
    const none = render({ status: "ok", leads: { ...page, data: [] } }, "si", { status: "closed" });
    expect(none).toContain(t.emptyFilter);
    expect(none).toContain(`href="/si/account/business/leads">${t.all}</a>`);
  });

  it("asks a guest to sign in, and tells a member without a verified business why there is nothing", () => {
    const t = getDictionary("ta");
    expect(render({ status: "guest" }, "ta")).toContain("/ta/sign-in");
    expect(render({ status: "none" }, "ta")).toContain(t.account.business.leads.none);
    expect(render({ status: "notVerified" }, "ta")).toContain(t.account.business.leads.notVerified);
    expect(render({ status: "closed" }, "ta")).toContain(t.account.business.closed);
  });
});

describe("the leads overview (K-5-04, 09 §5.10)", () => {
  it("shows leads today, those waiting (late ones marked) and the typical first answer", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale).account.business.leads;
      const markup = renderToStaticMarkup(<LeadsOverview summary={page.meta.summary} t={t} />);
      expect(audit(markup)).toEqual([]);
      expect(markup).toContain(`${t.today}</dt><dd class="text-xl font-semibold">7</dd>`);
      expect(markup).toContain(fill(t.overdue, { minutes: 60 }));
      expect(markup).toContain(fill(t.minutes, { count: 25 }));
    }
    const t = getDictionary("en").account.business.leads;
    const quiet = renderToStaticMarkup(<LeadsOverview summary={{ ...page.meta.summary, overdue: 0, response_seconds: null }} t={t} />);
    expect(quiet).toContain(t.responseNone);
    expect(quiet).not.toContain(fill(t.overdue, { minutes: 60 }));
  });

  it("says a time to answer as people do", () => {
    const t = getDictionary("en").account.business.leads;
    expect(responseTime(20, t)).toBe("1 min");
    expect(responseTime(25 * 60, t)).toBe("25 min");
    expect(responseTime(3 * 3600 + 600, t)).toBe("3 h");
    expect(responseTime(3 * 86_400, t)).toBe("3 days");
  });
});

describe("the lead inbox's address", () => {
  it("reads only the filters the API takes", () => {
    expect(leadFilters({ status: "new", source: "whatsapp", assignee: "mine", ad: "01M8AD000000000000000000AA", page: "3" })).toEqual({
      status: "new",
      source: "whatsapp",
      assignee: "mine",
      ad: "01M8AD000000000000000000AA",
      page: 3,
    });
    expect(leadFilters({ status: "open", source: "sms", assignee: "../me", ad: "x", page: "-2" })).toEqual({});
    expect(leadFilters({ assignee: AGENT, page: ["2", "3"] })).toEqual({ assignee: AGENT });
  });

  it("keeps the filters in the query, in every language's path", () => {
    expect(leadsHref("si", {})).toBe("/si/account/business/leads");
    expect(leadsHref("ta", { status: "new", page: 2 })).toBe("/ta/account/business/leads?status=new&page=2");
    expect(leadsHref("en", { status: undefined, page: 1, assignee: "unassigned" })).toBe("/en/account/business/leads?assignee=unassigned");
  });
});
