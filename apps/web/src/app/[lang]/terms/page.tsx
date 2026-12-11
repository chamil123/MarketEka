import type { Metadata } from "next";
import { LegalPage } from "@/components/legal/LegalPage";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";

export async function generateMetadata({ params }: PageProps<"/[lang]/terms">): Promise<Metadata> {
  return pageMetadata(params, "/terms", (lang) => getDictionary(lang).legal.terms);
}

export default async function Page({ params }: PageProps<"/[lang]/terms">) {
  const lang = await pageLocale(params);
  return <LegalPage kind="terms" locale={lang} t={getDictionary(lang)} />;
}
