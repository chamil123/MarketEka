import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { HelpPageView } from "@/components/help/HelpCentre";
import { Banner } from "@/components/ui/Banner";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { alternatesFor } from "@/i18n/metadata";
import { getPage, isPageKey } from "@/lib/api/pages";

export async function generateMetadata({ params }: PageProps<"/[lang]/help/[key]">): Promise<Metadata> {
  const { lang, key } = await params;
  if (!isLocale(lang) || !isPageKey(key)) return {};
  const answer = await getPage(lang, key);
  if (answer.status !== "ok" || answer.page.group !== "help") return { title: getDictionary(lang).help.title, robots: { index: false, follow: true } };

  return { title: answer.page.title, description: answer.page.summary, alternates: alternatesFor(lang, `/help/${answer.page.key}`) };
}

/**
 * One help page (K-4-21): /{lang}/help/{key}, the key being the page's address, chosen when it was
 * added ("posting", "decisions"). The about page has its own address, /{lang}/about.
 */
export default function HelpTopicPage({ params }: PageProps<"/[lang]/help/[key]">) {
  return (
    <section className="mx-auto max-w-3xl space-y-5">
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <Skeleton className="h-10" />
            <Skeleton className="h-48" />
          </div>
        }
      >
        <Topic params={params} />
      </Suspense>
    </section>
  );
}

async function Topic({ params }: { params: Promise<{ lang: string; key: string }> }) {
  const { lang, key } = await params;
  if (!isLocale(lang) || !isPageKey(key)) notFound();
  const t = getDictionary(lang);
  const answer = await getPage(lang, key);

  if (answer.status === "missing" || (answer.status === "ok" && answer.page.group !== "help")) notFound();
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.help.error}
      </Banner>
    );
  }

  return <HelpPageView page={answer.page} locale={lang} t={t} />;
}
