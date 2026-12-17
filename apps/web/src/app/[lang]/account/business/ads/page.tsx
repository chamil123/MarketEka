import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { TeamAdsArea } from "@/components/account/TeamAdsArea";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { teamAdFilters } from "@/lib/api/business";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/business/ads">): Promise<Metadata> {
  return pageMetadata(params, "/account/business/ads", (lang) => getDictionary(lang).account.business.ads.title, { robots: { index: false, follow: false } });
}

/**
 * A business's ads with its team's tools (K-5-05, BIZ-06; 09 §5.10 "Ads"): the ads with filters,
 * and for the chosen ones pause, put back on the site, mark sold, renew free and new prices. The
 * owner and managers manage every ad of the team; an agent their own. An ad's words and photos
 * stay its seller's to change, in My ads. Known only from the session, so the list streams in
 * Suspense; never indexed.
 */
export default async function TeamAdsPage({ params, searchParams }: PageProps<"/[lang]/account/business/ads">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const a = t.account.business.ads;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account/business")} className="inline-block text-sm text-primary underline">
        {a.back}
      </Link>
      <h1 className="text-2xl font-bold">{a.title}</h1>
      <p className="text-muted">{a.intro}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-11" />
            <Skeleton className="h-24" />
            <Skeleton className="h-20" />
            <Skeleton className="h-20" />
            <Skeleton className="h-20" />
          </div>
        }
      >
        <Ads locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Ads({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  return <TeamAdsArea locale={locale} t={t} filters={teamAdFilters(await searchParams)} />;
}
