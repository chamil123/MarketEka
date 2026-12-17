import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { audit } from "@/lib/a11y/audit";
import { isUlid, type Conversation, type ConversationView as Data } from "@/lib/api/chat";
import { ConversationView } from "./ConversationView";
import { Inbox, inboxHref } from "./Inbox";

const now = new Date("2026-12-03T06:00:00Z");

const conversation: Conversation = {
  id: "01M8FZX2RVG0TVW4JPENH73C27",
  role: "buying",
  business: null,
  for_team: false,
  status: "open",
  blocked_by_me: false,
  other: { id: "01M8SELLER0000000000000000", name: "Chathura P.", kind: "private", verified_business: null, phone_verified: true, id_checked: false, member_since: "2026-03-01T00:00:00Z", new_member: false, reachable: true, response: null },
  ad: {
    id: "01M8AD000000000000000000AA",
    slug: "toyota-axio-2017",
    title: "Toyota Axio 2017",
    text_lang: "en",
    price: { amount_minor: 485_000_000, currency: "LKR", period: null },
    photo: "https://api.test/p1/thumb",
    shown: true,
    available: true,
  },
  last_message: { kind: "text", body: "තවමත් තිබේද?", text_lang: "si", from_me: true, sent_at: "2026-12-03T05:30:00Z" },
  unread: 2,
  last_message_at: "2026-12-03T05:30:00Z",
};

const view: Data = {
  ...conversation,
  has_more: true,
  safety: "Stay in the chat here, and see the item before you pay.",
  safety_notice: { key: "vehicle", title: "Buying a vehicle", short: "See the vehicle and its CR book yourself. Never pay an advance." },
  messages: [
    {
      id: "01M8MSG0000000000000000001",
      from_me: true,
      by_us: true,
      author: null,
      client_key: "0123456789abcdef0123456789abcdef",
      kind: "text", image: null, offer: null,
      body: "Is it still available?",
      text_lang: "en",
      sent_at: "2026-12-03T05:00:00Z",
      delivered_at: "2026-12-03T05:01:00Z",
      read_at: "2026-12-03T05:10:00Z",
      warnings: [],
    },
    {
      id: "01M8MSG0000000000000000002",
      from_me: false,
      by_us: false,
      author: null,
      client_key: null,
      kind: "text", image: null, offer: null,
      body: "ඔව්. Pay the deposit at https://pay.example/x <script>alert(1)</script>",
      text_lang: null,
      sent_at: "2026-12-03T05:20:00Z",
      delivered_at: "2026-12-03T05:20:01Z",
      read_at: null,
      warnings: [
        { key: "advance_payment", text: "Never pay an advance before you have seen the item." },
        { key: "link", text: "Do not open links from people you do not know." },
      ],
    },
    { id: "01M8MSG0000000000000000003", from_me: true, by_us: true, author: null, client_key: null, kind: "text", image: null, offer: null, body: "தயவுசெய்து", text_lang: "ta", sent_at: "2026-12-03T05:30:00Z", delivered_at: "2026-12-03T05:31:00Z", read_at: null, warnings: [] },
    { id: "01M8MSG0000000000000000004", from_me: true, by_us: true, author: null, client_key: null, kind: "text", image: null, offer: null, body: "Hello?", text_lang: "en", sent_at: "2026-12-03T05:40:00Z", delivered_at: null, read_at: null, warnings: [] },
  ],
};

describe("the inbox (K-4-01)", () => {
  const t = getDictionary("en");
  const render = (box: "all" | "buying" | "selling" | "unread", conversations: Conversation[], lastPage = 1, page = 1) =>
    renderToStaticMarkup(<Inbox locale="en" t={t} box={box} inbox={{ conversations, page, lastPage, unread: 5 }} now={now} />);

  it("passes the accessibility audit, full or empty (K-4-26)", () => {
    expect(audit(render("all", [conversation], 3, 2))).toEqual([]);
    expect(audit(render("unread", []))).toEqual([]);
  });

  it("shows the boxes, the chosen one marked, with the unread count", () => {
    const markup = render("buying", [conversation]);

    expect(markup).toContain('href="/en/messages"');
    expect(markup).toMatch(/<a aria-current="page"[^>]*href="\/en\/messages\?box=buying">Buying<\/a>/);
    expect(markup).toMatch(/<a class="[^"]*" href="\/en\/messages">All<\/a>/);
    expect(markup).toContain('href="/en/messages?box=selling"');
    expect(markup).toContain("Unread 5</a>");
  });

  it("shows each conversation: the ad, the other person, the last message in its language, and the unread count in words", () => {
    const markup = render("all", [conversation]);

    expect(markup).toContain('href="/en/messages/01M8FZX2RVG0TVW4JPENH73C27"');
    expect(markup).toContain('<span class="truncate font-semibold" lang="en">Toyota Axio 2017</span>');
    expect(markup).toContain("Chathura P. · You are the buyer");
    expect(markup).toContain('You: <span lang="si">තවමත් තිබේද?</span>');
    expect(markup).toContain('<span class="sr-only">2 unread</span>');
    expect(markup).toContain("30 minutes ago");
  });

  it("says which conversations are blocked (K-4-07)", () => {
    expect(render("all", [conversation])).not.toContain(t.chat.blockedLabel);
    expect(render("all", [{ ...conversation, status: "blocked" }])).toContain(`<span> · ${t.chat.blockedLabel}</span>`);
  });

  it("says for which business the team answers a conversation (K-5-04)", () => {
    expect(render("all", [conversation])).not.toContain("For Lanka Motors");
    const team = render("selling", [{ ...conversation, role: "selling", business: "Lanka Motors", for_team: true }]);
    expect(team).toContain("Chathura P. · You are the seller<span> · For Lanka Motors</span>");
    expect(audit(team)).toEqual([]);
  });

  it("labels a new member (K-4-05)", () => {
    expect(render("all", [conversation])).not.toContain(t.chat.newMember);
    expect(render("all", [{ ...conversation, other: { ...conversation.other!, new_member: true } }])).toContain(
      `<span class="font-semibold text-warning"> · ${t.chat.newMember}</span>`,
    );
  });

  it("says when an ad or a person is gone, and when there is nothing yet", () => {
    const markup = render("all", [{ ...conversation, ad: null, other: null, unread: 0 }]);
    expect(markup).toContain(t.chat.adGone);
    expect(markup).toContain(t.ad.unnamed);
    expect(markup).not.toContain("sr-only\">0");

    expect(render("all", [])).toContain(t.chat.empty);
    expect(render("unread", [])).toContain(t.chat.emptyBox);
  });

  it("pages within the box", () => {
    const markup = render("selling", [conversation], 3, 2);
    expect(markup).toContain('href="/en/messages?box=selling"');
    expect(markup).toContain('href="/en/messages?box=selling&amp;page=3"');
    expect(inboxHref("si", "all", 1)).toBe("/si/messages");
    expect(inboxHref("ta", "unread", 2)).toBe("/ta/messages?box=unread&page=2");
  });
});

describe("a conversation (K-4-01)", () => {
  const t = getDictionary("si");
  const render = (data: Data, olderHref: string | null = null) => renderToStaticMarkup(<ConversationView locale="si" t={t} data={data} olderHref={olderHref} />);

  it("passes the accessibility audit (K-4-26)", () => {
    expect(audit(render(view, "/si/messages/01J?before=x"))).toEqual([]);
  });

  it("draws a message as plain text: a link in it is never clickable, and markup in it is never run", () => {
    const markup = render(view);

    expect(markup).toContain("https://pay.example/x");
    expect(markup).not.toContain('href="https://pay.example');
    expect(markup).not.toContain("<script>");
    expect(markup).toContain("&lt;script&gt;alert(1)&lt;/script&gt;");
  });

  it("marks each message with the language it was written in, and whose it is", () => {
    const markup = render(view);

    expect(markup).toContain('<p class="break-words whitespace-pre-wrap" lang="en">Is it still available?</p>');
    expect(markup).toContain('<p class="break-words whitespace-pre-wrap" lang="ta">தயவுசெய்து</p>');
    // Mixed scripts: no language claimed.
    expect(markup).toMatch(/<p class="break-words whitespace-pre-wrap">ඔව්\./);
    expect(markup).toContain(t.chat.fromMe);
    expect(markup).toContain(t.chat.fromThem);
  });

  it("marks the member's own messages sent, delivered or seen, in ticks and in words (K-4-02)", () => {
    const markup = render(view);

    expect(markup).toContain(`<span class="text-primary"> · <span aria-hidden="true">✓✓ </span>${t.chat.seen}</span>`);
    expect(markup).toContain(`<span> · <span aria-hidden="true">✓✓ </span>${t.chat.delivered}</span>`);
    expect(markup).toContain(`<span> · <span aria-hidden="true">✓ </span>${t.chat.sent}</span>`);
    // The other side's messages carry no mark.
    expect(markup.match(/aria-hidden="true">✓/g)).toHaveLength(3);
  });

  it("shows the other person's trust facts, the ad as it is now, and the safety line", () => {
    const markup = render(view, "/si/messages/01M8FZX2RVG0TVW4JPENH73C27?before=01M8MSG0000000000000000001");

    expect(markup).toContain("Chathura P.");
    expect(markup).toContain(t.ad.phoneVerified);
    expect(markup).toContain('href="/si/ad/toyota-axio-2017-01M8AD000000000000000000AA"');
    expect(markup).toContain("4,850,000");
    // The safety line is the API's, from the policy pack; the dictionary's only when there is none.
    expect(markup).toContain(view.safety!);
    expect(markup).not.toContain(t.chat.safety);
    expect(render({ ...view, safety: null })).toContain(t.chat.safety);
    expect(markup).toContain('href="/si/messages/01M8FZX2RVG0TVW4JPENH73C27?before=01M8MSG0000000000000000001"');
    expect(markup).toContain('href="/si/messages"');
  });

  it("gives the advice for the ad's kind at the top, with its page, and the centre when there is none (K-4-10)", () => {
    const markup = render(view);
    expect(markup).toContain("See the vehicle and its CR book yourself. Never pay an advance.");
    expect(markup).toMatch(new RegExp(`<a[^>]*href="/si/safety/vehicle"[^>]*>${t.safety.more}</a>`));
    const none = render({ ...view, safety_notice: null });
    expect(none).not.toContain(t.safety.more);
    expect(none).toContain('href="/si/safety"');
  });

  it("shows the warnings the API gave under the message that set them off, as notes with their icon (K-4-05)", () => {
    const markup = render(view);
    const notes = [...markup.matchAll(/<p role="note"[^>]*>(.*?)<\/p>/g)];

    expect(notes).toHaveLength(2);
    expect(notes[0][0]).toMatch(/class="[^"]*bg-warning-soft[^"]*text-warning"/);
    expect(notes[0][1]).toContain("<svg");
    expect(notes[0][1]).toContain("<span>Never pay an advance before you have seen the item.");
    expect(notes[1][1]).toContain("<span>Do not open links from people you do not know.");
    // "Why?" leads to the safety centre's advice for the ad's kind (K-4-10).
    expect(notes[0][1]).toContain('href="/si/safety/vehicle"');
    expect(notes[0][1]).toContain(`>${t.safety.why}</a>`);
    // Under the message they belong to, on its side.
    expect(markup.indexOf("pay.example/x")).toBeLessThan(notes[0].index!);
    expect(markup.indexOf("தயவுசெய்து")).toBeGreaterThan(notes[1].index!);
    expect(markup).toContain('<li class="flex flex-col gap-1 items-start">');
  });

  it("puts the page's actions in the header, after the trust facts (K-4-07)", () => {
    const markup = renderToStaticMarkup(<ConversationView locale="si" t={t} data={view} olderHref={null} actions={<p id="actions">menu</p>} />);
    expect(markup.indexOf(t.ad.phoneVerified)).toBeLessThan(markup.indexOf('<p id="actions">menu</p>'));
    expect(markup.indexOf('<p id="actions">menu</p>')).toBeLessThan(markup.indexOf("Toyota Axio 2017"));
  });

  it("says how the seller answers buyers, and never how a buyer does (K-4-09)", () => {
    const answering = { ...view.other!, response: { speed: "hour" as const, rate: 90 } };
    expect(render({ ...view, role: "buying", other: answering })).toContain(t.ad.replies.hour);
    expect(render({ ...view, role: "selling", other: answering })).not.toContain(t.ad.replies.hour);
    expect(render(view)).not.toContain(t.ad.replies.hour);
  });

  it("labels a new member next to their trust facts (K-4-05)", () => {
    expect(render(view)).not.toContain(t.chat.newMember);
    expect(render({ ...view, other: { ...view.other!, new_member: true } })).toContain(t.chat.newMember);
  });

  it("does not link an ad whose page is gone, and says it is no longer available", () => {
    const markup = render({ ...view, ad: { ...view.ad!, shown: false, available: false } });

    expect(markup).not.toContain('href="/si/ad/');
    expect(markup).toContain(t.chat.adEnded);
    expect(markup).not.toContain("4,850,000");
  });
});

describe("a business's conversation, on its team's side (K-5-04)", () => {
  const team: Data = {
    ...view,
    role: "selling",
    business: "Lanka Motors",
    for_team: true,
    other: { ...view.other!, name: "Ruwan", kind: "private" },
    messages: [
      { ...view.messages[1], id: "01M8MSG0000000000000000011", body: "Is the Axio still available?", text_lang: "en", warnings: [] },
      { ...view.messages[0], id: "01M8MSG0000000000000000012", from_me: false, by_us: true, author: "Nimal Perera", client_key: null, body: "Yes, it is." },
      { ...view.messages[0], id: "01M8MSG0000000000000000013", from_me: false, by_us: true, author: "", client_key: null, body: "Come on Saturday." },
      { ...view.messages[2], id: "01M8MSG0000000000000000014", body: "I will answer too." },
    ],
  };

  it("puts the team's messages on the business's side, a colleague's with their name, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const markup = renderToStaticMarkup(<ConversationView locale={locale} t={t} data={team} olderHref={null} />);

      expect(audit(markup)).toEqual([]);
      expect(markup).toContain(fill(t.chat.teamNote, { business: "Lanka Motors" }));
      expect(markup.match(/<li class="flex flex-col gap-1 items-end">/g)).toHaveLength(3);
      expect(markup).toContain(`<p class="text-xs text-muted" aria-hidden="true">Nimal Perera</p>`);
      expect(markup).toContain(fill(t.chat.fromColleague, { name: "Nimal Perera" }));
      // A colleague who gave no name.
      expect(markup).toContain(`<p class="text-xs text-muted" aria-hidden="true">${t.chat.colleague}</p>`);
      // The team's messages carry their mark; only the buyer's can be reported.
      expect(markup.match(/aria-hidden="true">✓/g)).toHaveLength(3);
      expect(markup.match(/\?message=/g)).toHaveLength(1);
      expect(markup).toContain("?message=01M8MSG0000000000000000011");
    }
  });

  it("shows the buyer no team: the business's messages are the other side's", () => {
    const t = getDictionary("en");
    const buyer: Data = { ...team, role: "buying", business: null, for_team: false, messages: team.messages.map((m) => ({ ...m, by_us: false, from_me: false, author: null })) };
    const markup = renderToStaticMarkup(<ConversationView locale="en" t={t} data={buyer} olderHref={null} />);
    expect(markup).not.toContain("Nimal Perera");
    expect(markup).not.toContain(fill(t.chat.teamNote, { business: "Lanka Motors" }));
  });
});

describe("chat ids", () => {
  it("asks the API only for ULIDs", () => {
    expect(isUlid("01M8FZX2RVG0TVW4JPENH73C27")).toBe(true);
    expect(isUlid("01m8fzx2rvg0tvw4jpenh73c27")).toBe(true);
    expect(isUlid("../me")).toBe(false);
    expect(isUlid("01M8FZX2RVG0TVW4JPENH73C2")).toBe(false);
    expect(isUlid("01M8FZX2RVG0TVW4JPENH73CIU")).toBe(false);
  });
});
