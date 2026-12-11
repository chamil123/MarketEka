import type { Metadata } from "next";
import { LegalPage } from "@/components/legal/LegalPage";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";

export async function generateMetadata({ params }: PageProps<"/[lang]/privacy">): Promise<Metadata> {
  return pageMetadata(params, "/privacy", (lang) => getDictionary(lang).legal.privacy);
}

export default async function Page({ params }: PageProps<"/[lang]/privacy">) {
  const lang = await pageLocale(params);
  return <LegalPage kind="privacy" locale={lang} t={getDictionary(lang)} />;
}
