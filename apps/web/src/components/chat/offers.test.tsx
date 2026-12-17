import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { formatPrice } from "@/i18n/format";
import { audit } from "@/lib/a11y/audit";
import type { ConversationView as Data } from "@/lib/api/chat";
import { Composer } from "./Composer";
import { ConversationView } from "./ConversationView";
import { answerOffer, rupees, sendOffer } from "./Offers";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn() }) }));

const CONVERSATION = "01m8conv000000000000000001";
const OFFER = "01m8msg0000000000000000021";

type Message = Data["messages"][number];

function message(extra: Partial<Message>): Message {
  return {
    id: OFFER,
    from_me: false,
    by_us: false,
    author: null,
    client_key: null,
    kind: "offer",
    image: null,
    offer: { amount_minor: 450_000_000, currency: "LKR", status: "open", answers: null },
    body: "",
    text_lang: null,
    sent_at: "2026-12-03T05:30:00Z",
    delivered_at: null,
    read_at: null,
    warnings: [],
    ...extra,
  };
}

function view(messages: Message[]): Data {
  return {
    id: CONVERSATION,
    role: "selling",
    status: "open",
    business: null,
    for_team: false,
    blocked_by_me: false,
    other: { id: "01M8BUYER00000000000000000", name: "Ruwan", kind: "private", verified_business: null, phone_verified: true, id_checked: false, member_since: "2026-03-01T00:00:00Z", new_member: false, reachable: true, response: null },
    ad: null,
    last_message: { kind: "offer", body: "", text_lang: null, from_me: false, sent_at: "2026-12-03T05:30:00Z" },
    unread: 1,
    last_message_at: "2026-12-03T05:30:00Z",
    has_more: false,
    safety: "Stay in the chat here, and see the item before you pay.",
    safety_notice: null,
    messages,
  };
}

describe("offers in chat (K-5-13, BUY-04)", () => {
  it("shows the other side's open offer with its price, and Accept and Decline only where it can be answered", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const o = t.chat.offer;
      const price = formatPrice(450_000_000, locale, "LKR");
      const html = renderToStaticMarkup(<ConversationView locale={locale} t={t} data={view([message({})])} olderHref={null} answerOffers />);
      expect(html).toContain(o.theirs.replace("{price}", price));
      expect(html).toContain(o.status.open);
      expect(html).toContain(`>${o.accept}<`);
      expect(html).toContain(`>${o.decline}<`);
      expect(audit(html)).toEqual([]);

      // Without the switch, on an older page, or for the member's own offer: no buttons.
      expect(renderToStaticMarkup(<ConversationView locale={locale} t={t} data={view([message({})])} olderHref={null} />)).not.toContain(`>${o.accept}<`);
      const mine = renderToStaticMarkup(<ConversationView locale={locale} t={t} data={view([message({ from_me: true, by_us: true })])} olderHref={null} answerOffers />);
      expect(mine).toContain(o.mine.replace("{price}", price));
      expect(mine).not.toContain(`>${o.accept}<`);
    }
  });

  it("says where an answered offer stands, and that accepting is not a payment", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const o = t.chat.offer;
      const price = formatPrice(450_000_000, locale, "LKR");
      const accepted = { amount_minor: 450_000_000, currency: "LKR", status: "accepted", answers: null };
      const html = renderToStaticMarkup(
        <ConversationView
          locale={locale}
          t={t}
          data={view([message({ offer: accepted }), message({ id: "01m8msg0000000000000000022", kind: "offer_answer", from_me: true, by_us: true, offer: { ...accepted, answers: OFFER } })])}
          olderHref={null}
          answerOffers
        />,
      );
      expect(html).toContain(o.status.accepted);
      expect(html).toContain(o.acceptedByMe.replace("{price}", price));
      expect(html).toContain(o.agreed);
      expect(html).not.toContain(`>${o.accept}<`);

      const declined = { amount_minor: 450_000_000, currency: "LKR", status: "declined", answers: OFFER };
      const no = renderToStaticMarkup(<ConversationView locale={locale} t={t} data={view([message({ kind: "offer_answer", offer: declined })])} olderHref={null} />);
      expect(no).toContain(o.declinedByThem.replace("{price}", price));
      expect(no).not.toContain(o.agreed);
    }
  });

  it("offers the box only where the page allows it, and it says an offer is not a payment", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const text = { ...t.chat, unknown: t.errors.unknown };
      expect(renderToStaticMarkup(<Composer locale={locale} conversationId={CONVERSATION} known={[]} side="buying" t={text} />)).not.toContain(t.chat.offer.make);
      const html = renderToStaticMarkup(<Composer locale={locale} conversationId={CONVERSATION} known={[]} side="buying" offers t={text} />);
      expect(html).toContain(t.chat.offer.make);
      expect(html).toContain(t.chat.offer.amountHint);
      expect(html).toContain('inputMode="numeric"');
      expect(audit(html)).toEqual([]);
    }
  });

  it("reads a typed price as whole rupees only", () => {
    expect(rupees("4,500,000")).toBe(4_500_000);
    expect(rupees(" 4 500 000 ")).toBe(4_500_000);
    expect(rupees("4500.50")).toBeNull();
    expect(rupees("0")).toBeNull();
    expect(rupees("Rs. 4500")).toBeNull();
    expect(rupees("")).toBeNull();
  });

  it("sends and answers an offer, and tells the member what the API said when it refuses", async () => {
    const t = { failed: "Not sent.", unknown: "Something went wrong." };
    const calls: { path: string; options: { body?: unknown; params: unknown } }[] = [];
    const api = (answer: unknown) => ({
      POST: vi.fn(async (path: string, options: { body?: unknown; params: unknown }) => {
        calls.push({ path, options });
        return answer;
      }) as never,
    });
    const ok = { data: { data: {} }, response: { status: 201 } };

    expect(await sendOffer(api(ok), CONVERSATION, 4_500_000, "0123456789abcdef", t)).toBeNull();
    expect(calls[0]).toMatchObject({ path: "/conversations/{id}/offers", options: { body: { amount: 4_500_000, client_key: "0123456789abcdef" } } });
    expect(await answerOffer(api(ok), CONVERSATION, OFFER, "accept", t)).toBeNull();
    expect(await answerOffer(api(ok), CONVERSATION, OFFER, "decline", t)).toBeNull();
    expect(calls.slice(1).map((call) => call.path)).toEqual(["/conversations/{id}/offers/{message}/accept", "/conversations/{id}/offers/{message}/decline"]);

    const closed = { error: { error: { code: "offer_closed", message: "This offer is no longer open.", request_id: "r" } }, response: { status: 409 } };
    expect(await answerOffer(api(closed), CONVERSATION, OFFER, "accept", t)).toBe("This offer is no longer open.");
    expect(await sendOffer(api({ response: { status: 503 } }), CONVERSATION, 1, "0123456789abcdef", t)).toBe("Not sent.");
  });
});
