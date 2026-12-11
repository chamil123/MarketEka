import type { Metadata } from "next";
import { SafetyCentre } from "@/components/safety/SafetyCentre";
import { Banner } from "@/components/ui/Banner";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { getSafetyTopics } from "@/lib/api/safety";

export async function generateMetadata({ params }: PageProps<"/[lang]/safety">): Promise<Metadata> {
  return pageMetadata(params, "/safety", (lang) => getDictionary(lang).safety.title);
}

/**
 * The safety centre (K-4-10, BUY-07; 09 §3 `/{lang}/safety`): what Marketeka never does, and the
 * advice for each kind of ad. The same for everyone; indexed (12 §4: useful and linkable).
 */
export default async function SafetyPage({ params }: PageProps<"/[lang]/safety">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const topics = await getSafetyTopics(lang);

  return (
    <section className="mx-auto max-w-3xl space-y-5">
      {topics === null ? (
        <>
          <h1 className="text-2xl font-bold">{t.safety.title}</h1>
          <Banner tone="caution" role="alert">
            {t.safety.error}
          </Banner>
        </>
      ) : (
        <SafetyCentre topics={topics} locale={lang} t={t} />
      )}
    </section>
  );
}
