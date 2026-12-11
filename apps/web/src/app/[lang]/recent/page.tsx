import type { Metadata } from "next";
import { Suspense } from "react";
import { DeviceViewedAds, ForgetViewed, MemberViewedTools } from "@/components/recent/RecentlyViewed";
import { ViewedAdList } from "@/components/recent/ViewedAdList";
import { cardText } from "@/components/search/AdCard";
import { Banner } from "@/components/ui/Banner";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { getRecentlyViewed } from "@/lib/api/viewed";

export async function generateMetadata({ params }: PageProps<"/[lang]/recent">): Promise<Metadata> {
  return pageMetadata(params, "/recent", (lang) => getDictionary(lang).recent.title, { robots: { index: false, follow: false } });
}

/**
 * Recently viewed ads (K-4-15, SRC-10; 09 §5.8): a member's from their account, the latest
 * first; a guest's from their own device, drawn in the browser. Reads the session, so the list
 * streams in Suspense. Never indexed.
 */
export default async function RecentPage({ params }: PageProps<"/[lang]/recent">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-3xl space-y-4">
      <h1 className="text-2xl font-bold">{t.recent.title}</h1>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-6" />
            <Skeleton className="h-64" />
          </div>
        }
      >
        <Viewed locale={lang} t={t} />
      </Suspense>
    </section>
  );
}

async function Viewed({ locale, t }: { locale: Locale; t: Dictionary }) {
  const answer = await getRecentlyViewed(locale);
  const text = { card: cardText(t), recent: t.recent };

  if (answer.status === "guest") {
    return (
      <>
        <p className="text-muted">{t.recent.introDevice}</p>
        <DeviceViewedAds locale={locale} t={text} />
      </>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.recent.error}
      </Banner>
    );
  }

  return (
    <>
      <p className="text-muted">{t.recent.intro}</p>
      <ViewedAdList
        ads={answer.ads}
        locale={locale}
        t={text}
        now={new Date()}
        remove={(viewed) => (
          <ForgetViewed
            id={viewed.ad.id}
            locale={locale}
            t={{ remove: t.recent.remove, title: fill(t.recent.removeLabel, { title: viewed.ad.title }), removed: t.recent.removed, network: t.errors.network }}
          />
        )}
      />
      <MemberViewedTools locale={locale} any={answer.ads.length > 0} t={{ clear: t.recent.clear, cleared: t.recent.cleared, network: t.errors.network }} />
    </>
  );
}
