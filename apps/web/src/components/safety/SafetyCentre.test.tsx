import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { SafetyCentre, SafetyTopicView } from "./SafetyCentre";

const t = getDictionary("ta");
const topics = [
  { key: "vehicle", title: "வாகனம் வாங்குதல்", short: "வாகனத்தையும் CR புத்தகத்தையும் நீங்களே பாருங்கள்." },
  { key: "rental", title: "இடம் வாடகைக்கு எடுத்தல்", short: "முற்பணம் செலுத்தும் முன் இடத்தைப் பாருங்கள்." },
];

describe("the safety centre (K-4-10)", () => {
  it("says what Marketeka never does, then links each topic, then how to report and the police number", () => {
    const markup = renderToStaticMarkup(<SafetyCentre topics={topics} locale="ta" t={t} />);

    expect(markup).toContain(`<h1 class="text-2xl font-bold">${t.safety.title}</h1>`);
    for (const never of [t.safety.neverCode, t.safety.neverLink, t.safety.neverMoney]) expect(markup).toContain(never);
    expect(markup).toContain('href="/ta/safety/vehicle"');
    expect(markup).toContain('href="/ta/safety/rental"');
    expect(markup).toContain("வாகனம் வாங்குதல்");
    // The report buttons are named as members see them.
    expect(markup).toContain(t.ad.report);
    expect(markup).toContain(t.chat.reportDanger);
    expect(markup.indexOf(t.safety.neverCode)).toBeLessThan(markup.indexOf("வாகனம் வாங்குதல்"));
  });

  it("shows one topic with its checklist in order, and the way back", () => {
    const markup = renderToStaticMarkup(
      <SafetyTopicView topic={{ ...topics[0], checklist: ["பகலில் வாகனத்தைப் பாருங்கள்.", "CR பெயரைச் சரிபாருங்கள்."] }} locale="ta" t={t} />,
    );

    expect(markup).toContain('href="/ta/safety"');
    expect(markup).toContain("<h1 class=\"text-2xl font-bold\">வாகனம் வாங்குதல்</h1>");
    expect(markup).toContain(`>${t.safety.checklist}</h2>`);
    expect(markup.indexOf("பகலில்")).toBeLessThan(markup.indexOf("CR பெயரை"));
    expect(markup).toContain('<ol class="list-decimal space-y-2 ps-6">');
  });
});
