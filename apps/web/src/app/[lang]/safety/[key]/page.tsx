import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { SafetyTopicView } from "@/components/safety/SafetyCentre";
import { Banner } from "@/components/ui/Banner";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { alternatesFor } from "@/i18n/metadata";
import { getSafetyTopic, isTopicKey } from "@/lib/api/safety";

export async function generateMetadata({ params }: PageProps<"/[lang]/safety/[key]">): Promise<Metadata> {
  const { lang, key } = await params;
  if (!isLocale(lang) || !isTopicKey(key)) return {};
  const answer = await getSafetyTopic(lang, key);
  if (answer.status !== "ok") return { title: getDictionary(lang).safety.title, robots: { index: false, follow: true } };

  return { title: answer.topic.title, description: answer.topic.short, alternates: alternatesFor(lang, `/safety/${answer.topic.key}`) };
}

/**
 * One topic of the safety centre (K-4-10): /{lang}/safety/{key}, the key being the policy pack's
 * ("vehicle", "rental"). Linked from the ad pages of its categories and from their conversations.
 */
export default function SafetyTopicPage({ params }: PageProps<"/[lang]/safety/[key]">) {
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
  if (!isLocale(lang) || !isTopicKey(key)) notFound();
  const t = getDictionary(lang);
  const answer = await getSafetyTopic(lang, key);

  if (answer.status === "missing") notFound();
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.safety.error}
      </Banner>
    );
  }

  return <SafetyTopicView topic={answer.topic} locale={lang} t={t} />;
}
