import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";
import { BlockedList } from "@/components/account/BlockedList";
import { EmailForm } from "@/components/account/EmailForm";
import { GoogleReturn } from "@/components/auth/GoogleReturn";
import { SignInFlow } from "@/components/auth/SignInFlow";
import { ChatMenu } from "@/components/chat/ChatMenu";
import { Warnings } from "@/components/chat/ConversationView";
import { HelpCentre, HelpPageView } from "@/components/help/HelpCentre";
import { PostSteps } from "@/components/post/PostSteps";
import { DataSaverSwitch, OfflineNote, ShowAllPhotos } from "@/components/pwa/AppParts";
import { SafetyCentre } from "@/components/safety/SafetyCentre";
import { AdCard } from "@/components/search/AdCard";
import { SearchBox } from "@/components/search/SearchBox";
import { BottomNavLinks } from "@/components/shell/Navigation";
import { navItems } from "@/components/shell/nav";
import { SiteFooter } from "@/components/shell/SiteFooter";
import { TopBar } from "@/components/shell/TopBar";
import { ToastProvider } from "@/components/ui/Toast";
import { CheckboxField, SelectField, TextAreaField, TextField } from "@/components/ui/Field";
import { getDictionary } from "@/i18n/dictionaries";
import type { SearchAdCard } from "@/lib/api/search";
import { audit } from "./audit";

vi.mock("next/navigation", () => ({ useRouter: () => ({ push: vi.fn(), refresh: vi.fn() }), usePathname: () => "/si", useSearchParams: () => new URLSearchParams() }));

/**
 * Accessibility (K-4-26; WCAG 2.2 AA): the shared parts of every page, and the screens people use
 * most, pass the markup audit (lib/a11y/audit.ts). Pages built from them inherit it; the bigger
 * screens are audited in their own tests (ad page, conversation, inbox, report form, top bar).
 */
describe("the markup audit itself", () => {
  it("finds what a screen reader or a keyboard would miss", () => {
    expect(audit('<img src="a.jpg"><a href="/x"></a><button><svg aria-hidden="true"></svg></button>')).toEqual([
      '<img> has no alt text',
      '<a href="/x"> is a link without a name',
      "<button> is a button without a name",
    ]);
    expect(audit('<input id="q" type="text"><select name="s"></select><input type="hidden" name="h">')).toEqual([
      '<input id="q" type="text"> is a form field without a label',
      '<select name="s"> is a form field without a label',
    ]);
    expect(audit('<p id="a">x</p><p id="a">y</p><input aria-label="Q" aria-describedby="nope" tabindex="2">')).toEqual([
      'id "a" is used 2 times',
      '<input> aria-describedby names "nope", which is not on the page',
      "<input> has tabindex 2",
    ]);
  });

  it("accepts names given by words, aria-label, an image's alt, or a label around the field", () => {
    expect(
      audit('<a href="/"><img src="logo.svg" alt="Marketeka"></a><button aria-label="Close">×</button><label>Name <input type="text"></label><label for="e">Email</label><input id="e"><img src="x" alt="">'),
    ).toEqual([]);
  });
});

describe("the shared parts of every page pass the audit (K-4-26)", () => {
  const si = getDictionary("si");
  const en = getDictionary("en");

  it.each([
    ["the footer", <SiteFooter key="f" locale="si" t={si} />],
    ["the phone's bottom bar", <BottomNavLinks key="b" items={navItems("ta", getDictionary("ta").nav)} label="nav" unreadLabel="{count}" unread={3} />],
    ["the offline note, data saver switch and photo button", <div key="p"><OfflineNote text={en.pwa.offline} /><DataSaverSwitch label="Data saver" on="on" off="off" hint="hint" /><ShowAllPhotos label="Show all 4 photos" /></div>],
    ["the search box", <SearchBox key="s" locale="en" t={en.search} address={{ q: "axio", category: "cars" }} />],
    ["the posting steps", <PostSteps key="ps" t={si} current={2} category="cars" />],
    [
      "the form fields, with hints and errors",
      <form key="ff">
        <TextField id="name" label="Name" hint="As on your ID" error="Enter a name" />
        <TextAreaField id="about" label="About" hint="Optional" />
        <SelectField id="district" label="District">
          <option value="">—</option>
        </SelectField>
        <CheckboxField id="agree" label="I agree" error="Required" />
      </form>,
    ],
    ["a chat warning and the chat menu", <div key="c"><Warnings warnings={[{ key: "advance", text: "Never pay an advance." }]} why={{ href: "/en/safety", label: "Why?" }} /><ChatMenu locale="en" conversationId="01J" name="Nimal" canBlock={false} blockedByMe={false} t={{ ...en.chat, network: "", unknown: "" }} /></div>],
  ])("%s", (_name, element) => {
    expect(audit(renderToStaticMarkup(element))).toEqual([]);
  });

  it("an ad card, a result or not, with or without a photo", () => {
    const ad: SearchAdCard = {
      id: "01JD6S1E7Y0000000000000001", slug: "toyota-axio", title: "Toyota Axio 2017", text_lang: "en", ad_type: "sell",
      price: { amount_minor: 485_000_000, currency: "LKR", period: null }, place: { city: "Nugegoda", district: "Colombo" }, facts: ["2017"],
      photo: "https://api.example/p/thumb", photo_count: 3, seller_kind: "private", seller_phone_verified: true, seller_verified_business: false, urgent: false, reserved: false, published_at: "2026-11-30T04:00:00Z",
    };
    for (const card of [
      <AdCard key="1" ad={ad} locale="en" t={en} now={new Date("2026-12-01T00:00:00Z")} result={{ position: 1, page: 1 }} />,
      <AdCard key="2" ad={{ ...ad, photo: null, photo_count: 0 }} locale="si" t={si} now={new Date("2026-12-01T00:00:00Z")} priority />,
    ]) {
      expect(audit(renderToStaticMarkup(card))).toEqual([]);
    }
  });

  it("the top bar and the sign-in form, the first things every visitor meets", () => {
    const ta = getDictionary("ta");
    expect(audit(renderToStaticMarkup(<TopBar locale="ta" t={ta} items={navItems("ta", ta.nav)} />))).toEqual([]);
    expect(
      audit(
        renderToStaticMarkup(
          <ToastProvider closeLabel={en.common.close}>
            <SignInFlow locale="en" t={{ signIn: en.signIn, errors: en.errors, common: en.common }} methods={{ email: true, google: true }} />
          </ToastProvider>,
        ),
      ),
    ).toEqual([]);
    // Google's return page, and adding an email on the account page (K-1-12).
    expect(audit(renderToStaticMarkup(<GoogleReturn locale="en" t={{ ...en.signIn.googleReturn, network: en.errors.network }} />))).toEqual([]);
    const verify = { ...en.account.data.verify, neverShare: en.signIn.neverShare, network: en.errors.network, unknown: en.errors.unknown };
    expect(
      audit(
        renderToStaticMarkup(
          <ToastProvider closeLabel={en.common.close}>
            <EmailForm
              locale="en"
              current={null}
              t={{ ...en.account.emailSection, invalid: en.signIn.emailInvalid, neverShare: en.signIn.neverShareEmail, network: en.errors.network, unknown: en.errors.unknown, verify }}
            />
          </ToastProvider>,
        ),
      ),
    ).toEqual([]);
    // The members one blocked (K-4-07).
    const blocked = renderToStaticMarkup(
      <ToastProvider closeLabel={en.common.close}>
        <BlockedList
          locale="en"
          initial={[{ id: "01JMEMBER0000000000000000A", name: null, member_since: "2026-01-05T10:00:00Z", blocked_at: "2026-12-01T10:00:00Z" }]}
          t={{ ...en.account.blocked, network: en.errors.network, unknown: en.errors.unknown }}
        />
      </ToastProvider>,
    );
    expect(audit(blocked)).toEqual([]);
    expect(blocked).toContain("A member since 5 Jan 2026");
  });

  it("the help centre, a help page, and the safety centre", () => {
    const pages = [{ key: "posting", group: "help" as const, title: "Posting an ad", summary: "How to post." }];
    expect(audit(renderToStaticMarkup(<HelpCentre pages={pages} contactEmail="help@example.lk" locale="en" t={en} />))).toEqual([]);
    expect(audit(renderToStaticMarkup(<HelpPageView page={{ key: "posting", group: "help", title: "Posting an ad", summary: "", body: "## Steps\n\n- One\n- Two", updated_at: null }} locale="en" t={en} />))).toEqual([]);
    expect(audit(renderToStaticMarkup(<SafetyCentre topics={[{ key: "vehicle", title: "Buying a vehicle", short: "See it first." }]} locale="en" t={en} />))).toEqual([]);
  });
});
