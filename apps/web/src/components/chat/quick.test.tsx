import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import { Composer, QuickReplies } from "./Composer";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn() }) }));

describe("quick replies in chat (K-5-12, MSG-05)", () => {
  it("offers the buyer questions and the seller answers, in every language", () => {
    for (const locale of LOCALES) {
      const t = getDictionary(locale);
      const q = t.chat.quick;
      expect(Object.values(q.buying)).toHaveLength(4);
      expect(Object.values(q.selling)).toHaveLength(4);
      for (const side of ["buying", "selling"] as const) {
        const html = renderToStaticMarkup(<Composer locale={locale} conversationId="01JCONVERSATION00000000000" known={[]} side={side} t={{ ...t.chat, unknown: t.errors.unknown }} />);
        for (const reply of Object.values(q[side])) expect(html).toContain(reply.replace(/'/g, "&#x27;"));
        for (const reply of Object.values(q[side === "buying" ? "selling" : "buying"])) expect(html).not.toContain(reply.replace(/'/g, "&#x27;"));
        expect(html).toContain(`aria-label="${q.label}"`);
        expect(audit(html)).toEqual([]);
      }
    }
  });

  it("is a plain button each, tall enough for a thumb, and puts the line in the box rather than sending it", () => {
    const picked: string[] = [];
    const html = renderToStaticMarkup(<QuickReplies replies={["Is this still available?"]} label="Quick replies" hint="Tap one." onPick={(text) => picked.push(text)} />);
    expect(html).toMatch(/<button type="button"[^>]*min-h-11/);
    expect(html).not.toContain("aria-pressed");
    expect(html).not.toContain('type="submit"');
    expect(picked).toEqual([]);
    expect(renderToStaticMarkup(<QuickReplies replies={[]} label="Quick replies" hint="Tap one." onPick={() => undefined} />)).toBe("");
  });

  it("has no phone number, link or price in any ready-made line", () => {
    for (const locale of LOCALES) {
      const q = getDictionary(locale).chat.quick;
      for (const reply of [...Object.values(q.buying), ...Object.values(q.selling)]) expect(reply).not.toMatch(/\d|https?:|www\./);
    }
  });
});
