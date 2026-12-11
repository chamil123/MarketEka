import type { Metadata } from "next";
import { RulesList } from "@/components/legal/RulesList";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { getRules } from "@/lib/api/rules";

export async function generateMetadata({ params }: PageProps<"/[lang]/rules">): Promise<Metadata> {
  return pageMetadata(params, "/rules", (lang) => getDictionary(lang).rules.title);
}

/**
 * The posting rules with their codes (K-2-18, BR7; 09 §3 /{lang}/rules): what is not allowed,
 * why, and how to fix an ad that breaks a rule. Every return or removal names one of these codes.
 */
export default async function RulesPage({ params }: PageProps<"/[lang]/rules">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const groups = await getRules(lang);

  return (
    <section className="mx-auto max-w-3xl space-y-5">
      <h1 className="text-2xl font-bold">{t.rules.title}</h1>
      <p>{t.rules.intro}</p>
      <RulesList groups={groups} t={t.rules} />
    </section>
  );
}
