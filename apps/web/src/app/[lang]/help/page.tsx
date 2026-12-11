import type { Metadata } from "next";
import { HelpCentre } from "@/components/help/HelpCentre";
import { Banner } from "@/components/ui/Banner";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { getSiteMeta } from "@/lib/api/meta";
import { getHelpPages } from "@/lib/api/pages";

export async function generateMetadata({ params }: PageProps<"/[lang]/help">): Promise<Metadata> {
  return pageMetadata(params, "/help", (lang) => getDictionary(lang).help.title);
}

/**
 * The help centre (K-4-21, ADM-05; 09 §3 `/{lang}/help`, "Help and contact"): the help pages staff
 * keep in the back office, and how to reach Marketeka. The same for everyone; indexed.
 */
export default async function HelpPage({ params }: PageProps<"/[lang]/help">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const [pages, meta] = await Promise.all([getHelpPages(lang), getSiteMeta(lang)]);

  return (
    <section className="mx-auto max-w-3xl space-y-5">
      {pages === null ? (
        <>
          <h1 className="text-2xl font-bold">{t.help.title}</h1>
          <Banner tone="caution" role="alert">
            {t.help.error}
          </Banner>
        </>
      ) : (
        <HelpCentre pages={pages} contactEmail={meta.contactEmail} locale={lang} t={t} />
      )}
    </section>
  );
}
