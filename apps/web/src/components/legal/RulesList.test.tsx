import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import { getDictionary } from "@/i18n/dictionaries";
import { RulesList } from "./RulesList";

const groups = [
  {
    key: "P",
    name: "තහනම් භාණ්ඩ",
    rules: [{ code: "P01", title: "ආයුධ සහ පුපුරණ ද්‍රව්‍ය", explanation: "ගිනි අවි දැන්වීමට ඉඩ නොදේ.", fix_hint: "මෙම දැන්වීම පළ කළ නොහැක.", decision: "remove" }],
  },
  {
    key: "C",
    name: "දැන්වීමේ අන්තර්ගතය",
    rules: [{ code: "C04", title: "ඡායාරූප", explanation: "ඡායාරූප භාණ්ඩය පෙන්විය යුතුය.", fix_hint: "භාණ්ඩයේම ඡායාරූපයක් එක් කරන්න.", decision: "return" }],
  },
];

describe("the posting rules page (K-2-18)", () => {
  it("lists the rules by group, each with its code as an anchor", () => {
    const t = getDictionary("si").rules;
    const markup = renderToStaticMarkup(<RulesList groups={groups} t={t} />);

    expect(markup).toContain('id="P01"');
    expect(markup).toContain('id="C04"');
    expect(markup).toContain('href="#group-C"');
    expect(markup.indexOf("තහනම් භාණ්ඩ")).toBeLessThan(markup.indexOf("දැන්වීමේ අන්තර්ගතය"));
    // A rule the seller can fix says how; one that cannot be fixed says what happens.
    expect(markup).toContain(`${t.fix}</span> භාණ්ඩයේම ඡායාරූපයක් එක් කරන්න.`);
    expect(markup).toContain(`${t.then}</span> මෙම දැන්වීම පළ කළ නොහැක.`);
  });

  it("says when the rules cannot be shown", () => {
    expect(renderToStaticMarkup(<RulesList groups={[]} t={getDictionary("en").rules} />)).toContain("The rules cannot be shown right now.");
  });
});
