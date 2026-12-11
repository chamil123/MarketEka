import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { TrustFacts, replyText } from "./TrustFacts";

const t = getDictionary("si");
const facts = { phone_verified: true, member_since: "2026-03-01T00:00:00Z", live_ads: 2, response: null };

describe("trust facts (K-4-09, TRS-05)", () => {
  it("says what was checked as a badge, and the rest in words", () => {
    const markup = renderToStaticMarkup(<TrustFacts facts={facts} locale="si" t={t} />);
    expect(markup).toContain(t.ad.phoneVerified);
    expect(markup).toContain("සජීවී දැන්වීම්: 2");
    expect(markup.indexOf(t.ad.phoneVerified)).toBeLessThan(markup.indexOf("සජීවී දැන්වීම්"));
    expect(markup).not.toContain(t.ad.replies.hour);
    expect(markup).not.toContain(t.chat.newMember);
  });

  it("draws only the facts it is given: no live ads in chat, a new account as a label", () => {
    const markup = renderToStaticMarkup(<TrustFacts facts={{ phone_verified: false, member_since: null, new_member: true }} locale="si" t={t} />);
    expect(markup).not.toContain(t.ad.phoneVerified);
    expect(markup).not.toContain("සජීවී දැන්වීම්");
    expect(markup).toContain(t.chat.newMember);
  });

  it("shows a verified business first, only when staff verified it (K-5-01)", () => {
    const markup = renderToStaticMarkup(<TrustFacts facts={{ ...facts, verified_business: "Lanka Motors" }} locale="si" t={t} />);
    expect(markup).toContain(t.ad.verifiedBusiness);
    expect(markup.indexOf(t.ad.verifiedBusiness)).toBeLessThan(markup.indexOf(t.ad.phoneVerified));
    expect(renderToStaticMarkup(<TrustFacts facts={{ ...facts, verified_business: null }} locale="si" t={t} />)).not.toContain(t.ad.verifiedBusiness);
  });

  it("says how the seller answers buyers, once the API gives it", () => {
    const markup = renderToStaticMarkup(<TrustFacts facts={{ ...facts, response: { speed: "hours", rate: 88 } }} locale="si" t={t} />);
    expect(markup).toContain(t.ad.replies.hours);
    expect(markup).toContain("88%");
    const en = getDictionary("en");
    expect(replyText({ speed: "hour", rate: 90 }, en)).toBe("Usually replies within an hour · answers 90% of chats");
    expect(replyText({ speed: "days", rate: 40 }, en)).toBe("Usually takes more than a day to reply · answers 40% of chats");
  });
});
