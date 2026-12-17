import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import type { ConversationView as Data } from "@/lib/api/chat";
import { Composer } from "./Composer";
import { ConversationView } from "./ConversationView";
import { Inbox } from "./Inbox";
import { sendPhoto } from "./PhotoButton";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn() }) }));

const CONVERSATION = "01m8conv000000000000000001";
const PHOTO = "01m8msg0000000000000000009";

const view: Data = {
  id: CONVERSATION,
  role: "selling",
  status: "open",
  business: null,
  for_team: false,
  blocked_by_me: false,
  other: { id: "01M8BUYER00000000000000000", name: "Ruwan", kind: "private", verified_business: null, phone_verified: true, id_checked: false, member_since: "2026-03-01T00:00:00Z", new_member: false, reachable: true, response: null },
  ad: null,
  last_message: { kind: "image", body: "", text_lang: null, from_me: false, sent_at: "2026-12-03T05:30:00Z" },
  unread: 1,
  last_message_at: "2026-12-03T05:30:00Z",
  has_more: false,
  safety: "Stay in the chat here, and see the item before you pay.",
  safety_notice: null,
  messages: [
    {
      id: PHOTO,
      from_me: false,
      by_us: false,
      author: null,
      client_key: null,
      kind: "image",
      image: { width: 1200, height: 900, thumb_width: 400, thumb_height: 300 },
      offer: null,
      body: "",
      text_lang: null,
      sent_at: "2026-12-03T05:30:00Z",
      delivered_at: null,
      read_at: null,
      warnings: [{ key: "receipt_image", text: "A photo of a payment slip can be faked. Check your own bank account." }],
    },
  ],
};

describe("photos in chat (K-5-12, MSG-06)", () => {
  it("shows a photo small, links to the large one through the website, and warns about payment slips", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const html = renderToStaticMarkup(<ConversationView locale={locale} t={t} data={view} olderHref={null} />);
      const path = `/${locale}/messages/${CONVERSATION}/photos/${PHOTO}`;
      expect(html).toContain(`href="${path}"`);
      expect(html).toContain(`src="${path}?size=thumb"`);
      expect(html).toContain('width="400"');
      expect(html).toContain('height="300"');
      expect(html).toContain(`alt="${t.chat.photo.open}"`);
      expect(html).toContain("A photo of a payment slip can be faked.");
      // Never the API's or the storage's own address: only the people in the conversation get it.
      expect(html).not.toContain("/api/v1/");
      expect(audit(html)).toEqual([]);
    }
  });

  it("says Photo in the list of conversations, not an empty line", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const html = renderToStaticMarkup(<Inbox locale={locale} t={t} inbox={{ conversations: [view], page: 1, lastPage: 1, unread: 1 }} box="all" now={new Date("2026-12-03T06:00:00Z")} />);
      expect(html).toContain(t.chat.photo.label);
    }
  });

  it("offers the photo button only where the page allows it", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const text = { ...t.chat, unknown: t.errors.unknown };
      const without = renderToStaticMarkup(<Composer locale={locale} conversationId={CONVERSATION} known={[]} side="buying" t={text} />);
      expect(without).not.toContain('type="file"');
      const html = renderToStaticMarkup(<Composer locale={locale} conversationId={CONVERSATION} known={[]} side="buying" photos t={text} />);
      expect(html).toContain('type="file"');
      expect(html).toContain('accept="image/jpeg,image/png,image/webp"');
      expect(html).toContain(t.chat.photo.add);
      expect(html).toContain(t.chat.photo.hint);
      expect(audit(html)).toEqual([]);
    }
  });

  it("sends the file with its key, and tells the member what the API said when it refuses", async () => {
    const t = { failed: "Not sent.", unknown: "Something went wrong." };
    const file = new Blob(["x"], { type: "image/jpeg" });
    const calls: { path: string; body: FormData }[] = [];
    const api = (answer: unknown) => ({
      POST: vi.fn(async (path: string, options: { body: FormData }) => {
        calls.push({ path, body: options.body });
        return answer;
      }) as never,
    });

    expect(await sendPhoto(api({ data: { data: {} }, response: { status: 201 } }), CONVERSATION, file, "0123456789abcdef", t)).toBeNull();
    expect(calls[0].path).toBe("/conversations/{id}/images");
    expect(calls[0].body.get("client_key")).toBe("0123456789abcdef");
    expect(calls[0].body.get("photo")).toBeInstanceOf(Blob);

    const refused = { error: { error: { code: "image_too_early", message: "Wait for their answer first.", request_id: "r" } }, response: { status: 409 } };
    expect(await sendPhoto(api(refused), CONVERSATION, file, "0123456789abcdef", t)).toBe("Wait for their answer first.");
    expect(await sendPhoto(api({ response: { status: 503 } }), CONVERSATION, file, "0123456789abcdef", t)).toBe("Not sent.");
    expect(await sendPhoto({ POST: vi.fn(async () => Promise.reject(new Error("offline"))) as never }, CONVERSATION, file, "0123456789abcdef", t)).toBe("Not sent.");
  });
});
