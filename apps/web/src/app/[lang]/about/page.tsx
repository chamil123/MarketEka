import type { Metadata } from "next";
import { HelpPageView } from "@/components/help/HelpCentre";
import { Banner } from "@/components/ui/Banner";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { getPage } from "@/lib/api/pages";

export async function generateMetadata({ params }: PageProps<"/[lang]/about">): Promise<Metadata> {
  return pageMetadata(params, "/about", (lang) => getDictionary(lang).about.title);
}

/**
 * About Marketeka (K-4-21; 09 §3 `/{lang}/about`): the page staff keep in the back office, then the
 * help centre, the safety centre, the rules and the legal texts. The same for everyone; indexed.
 */
export default async function AboutPage({ params }: PageProps<"/[lang]/about">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const answer = await getPage(lang, "about");

  return (
    <section className="mx-auto max-w-3xl space-y-5">
      {answer.status === "ok" ? (
        <HelpPageView page={answer.page} locale={lang} t={t} />
      ) : (
        <>
          <h1 className="text-2xl font-bold">{t.about.title}</h1>
          <Banner tone="caution" role="alert">
            {t.about.error}
          </Banner>
        </>
      )}
    </section>
  );
}
