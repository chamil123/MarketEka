import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { HelpCentre, HelpPageView } from "./HelpCentre";

const si = getDictionary("si");
const pages = [
  { key: "posting", group: "help" as const, title: "දැන්වීමක් පළ කිරීම", summary: "පළ කරන ආකාරය." },
  { key: "decisions", group: "help" as const, title: "දැන්වීමක් ආපසු එවූ විට", summary: "අභියාචනා." },
];

describe("the help centre (K-4-21)", () => {
  it("links each help page in order, then the other pages, then how to reach us", () => {
    const markup = renderToStaticMarkup(<HelpCentre pages={pages} contactEmail={null} locale="si" t={si} />);

    expect(markup).toContain(`<h1 class="text-2xl font-bold">${si.help.title}</h1>`);
    expect(markup).toContain('href="/si/help/posting"');
    expect(markup.indexOf('href="/si/help/posting"')).toBeLessThan(markup.indexOf('href="/si/help/decisions"'));
    for (const path of ["/si/safety", "/si/rules", "/si/terms", "/si/privacy"]) expect(markup).toContain(`href="${path}"`);
    // The report buttons, named as members see them, and the police number; no address until one is set.
    expect(markup).toContain(si.ad.report);
    expect(markup).toContain(si.seller.report);
    expect(markup).toContain(si.chat.reportDanger);
    expect(markup).not.toContain("mailto:");
  });

  it("gives the contact address as a mail link, in the language's own word order", () => {
    const ta = getDictionary("ta");
    const markup = renderToStaticMarkup(<HelpCentre pages={pages} contactEmail="help@example.lk" locale="ta" t={ta} />);
    const [before, after] = ta.help.contactEmail.split("{email}");

    expect(markup).toContain(`${before}<a href="mailto:help@example.lk" class="font-semibold text-primary underline">help@example.lk</a>${after}`);
  });
});

describe("a help page and the about page (K-4-21)", () => {
  const body = "ඔබ පුරනය වන්නේ ඔබගේ දුරකථන අංකයෙන්.\n\n## ඔබගේ දත්ත\n\n- පිටපතක්\n- ගිණුම වසා දැමීම\n\n<script>alert(1)</script>";

  it("shows a help page's body as plain text in blocks, with the way back to help", () => {
    const markup = renderToStaticMarkup(
      <HelpPageView page={{ key: "account", group: "help", title: "ඔබගේ ගිණුම", summary: "", body, updated_at: null }} locale="si" t={si} />,
    );

    expect(markup).toContain('href="/si/help"');
    expect(markup).toContain(si.help.backToHelp);
    expect(markup).toContain('<h1 class="text-3xl font-bold">ඔබගේ ගිණුම</h1>');
    expect(markup).toContain(">ඔබගේ දත්ත</h2>");
    expect(markup).toContain("<li>පිටපතක්</li><li>ගිණුම වසා දැමීම</li>");
    // Nothing in a page becomes markup.
    expect(markup).not.toContain("<script>");
    expect(markup).toContain("&lt;script&gt;");
  });

  it("shows the about page without the way back, and with the help centre among the links", () => {
    const markup = renderToStaticMarkup(
      <HelpPageView page={{ key: "about", group: "about", title: "මාකටේකා ගැන", summary: "", body: "මාකටේකා යනු ශ්‍රී ලංකාව සඳහා වූ අඩවියකි.", updated_at: null }} locale="si" t={si} />,
    );

    expect(markup).not.toContain(si.help.backToHelp);
    expect(markup).toContain(`aria-label="${si.about.more}"`);
    expect(markup).toContain('href="/si/help"');
  });
});
