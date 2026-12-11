import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { audit } from "@/lib/a11y/audit";
import type { ReportReason } from "@/lib/api/reports";
import { BlockButton } from "./BlockButton";
import { ChatMenu } from "./ChatMenu";
import { ReasonChoice, ReportForm } from "./ReportForm";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }) }));

const id = "01M8FZX2RVG0TVW4JPENH73C27";
const dictionary = getDictionary("si");
const t = { ...dictionary.chat, back: dictionary.chat.backToConversation, network: dictionary.errors.network, unknown: dictionary.errors.unknown };
const reasons: ReportReason[] = [
  { key: "advance_payment", label: "භාණ්ඩය දැකීමට පෙර මුදල් ගෙවන්නැයි ඉල්ලුවා", needs_details: false },
  { key: "harassment", label: "අපහාස, තර්ජන හෝ හිරිහැර", needs_details: false },
  { key: "other", label: "වෙනත් දෙයක්", needs_details: true },
];

describe("the conversation's menu (K-4-07)", () => {
  const menu = (canBlock: boolean, blockedByMe: boolean) =>
    renderToStaticMarkup(<ChatMenu locale="si" conversationId={id} name="Chathura P." canBlock={canBlock} blockedByMe={blockedByMe} t={t} />);

  it("opens without script, and offers report and block", () => {
    const markup = menu(true, false);
    expect(markup).toMatch(/^<details/);
    expect(markup).toContain(`<span aria-hidden="true" class="text-lg leading-none">⋮</span>${t.more}`);
    expect(markup).toContain(`href="/si/messages/${id}/report"`);
    expect(markup).toContain(`>${t.report}</a>`);
    expect(markup).toContain(`>${t.block}</button>`);
  });

  it("offers unblock to the one who blocked, and no block when the account is gone", () => {
    expect(menu(true, true)).toContain(`>${t.unblock}</button>`);
    expect(menu(true, true)).not.toContain(`>${t.block}</button>`);
    expect(menu(false, false)).not.toContain("<button");
    expect(menu(false, false)).toContain(`>${t.report}</a>`);
  });

  it("asks before blocking, never before unblocking", () => {
    const blockButton = renderToStaticMarkup(<BlockButton locale="si" conversationId={id} name="Chathura P." blocked={false} t={t} />);
    expect(blockButton).not.toContain("Chathura P.");
    expect(blockButton).toContain('type="button"');
    const unblock = renderToStaticMarkup(<BlockButton locale="si" conversationId={id} name="Chathura P." blocked t={t} />);
    expect(unblock).toContain(t.unblock);
  });
});

describe("the report form (K-4-07)", () => {
  const form = (canBlock: boolean) =>
    renderToStaticMarkup(<ReportForm locale="si" target="conversation" id={id} name="Chathura P." reasons={reasons} canBlock={canBlock} back={`/si/messages/${id}`} t={t} />);

  it("passes the accessibility audit, with block offered or not (K-4-26)", () => {
    expect(audit(form(true))).toEqual([]);
    expect(audit(form(false))).toEqual([]);
  });

  it("offers the API's reasons as one radio group, none chosen for the member", () => {
    const markup = form(true);
    expect(markup).toContain(`<legend class="mb-1 font-semibold">${t.reportReason}</legend>`);
    expect(markup.match(/type="radio"/g)).toHaveLength(3);
    expect(markup).not.toContain("checked");
    expect(markup).toContain('for="report-reason-other"');
    expect(markup).toContain("<span>වෙනත් දෙයක්</span>");
  });

  it("asks for their own words, and offers a block that is never ticked for them", () => {
    const markup = form(true);
    expect(markup).toContain(`<label for="report-details" class="block font-semibold">${t.reportDetails}</label>`);
    expect(markup).toContain("Chathura P. ද අවහිර කරන්න");
    expect(markup).toMatch(/<input id="report-block" type="checkbox"(?![^>]*checked)[^>]*>/);
    expect(markup).toContain(`>${t.reportSend}</button>`);
  });

  it("does not offer a block that is already in place", () => {
    expect(form(false)).not.toContain('id="report-block"');
  });

  it("never offers a block when the report is about an ad (K-4-08)", () => {
    const ad = renderToStaticMarkup(
      <ReportForm locale="si" target="ad" id={id} name="Chathura P." reasons={reasons} canBlock back="/si/ad/toyota-axio-2017-01M8FZX2RVG0TVW4JPENH73C27" t={{ ...t, back: dictionary.ad.backToAd }} />,
    );
    expect(ad).not.toContain('id="report-block"');
    expect(ad.match(/type="radio"/g)).toHaveLength(3);
    expect(ad).toContain(`>${t.reportSend}</button>`);
  });

  it("ties an error to the group of reasons", () => {
    const markup = renderToStaticMarkup(<ReasonChoice reasons={reasons} chosen={null} onChoose={() => undefined} legend={t.reportReason} error={t.reportChoose} />);
    expect(markup).toContain('<fieldset class="space-y-1" aria-describedby="report-reason-error">');
    expect(markup).toContain(`<p id="report-reason-error" class="text-sm font-medium text-danger">${t.reportChoose}</p>`);
  });
});
