import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { BusinessFiguresArea } from "@/components/account/BusinessFigures";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { figureFilters } from "@/lib/api/figures";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/business/figures">): Promise<Metadata> {
  return pageMetadata(params, "/account/business/figures", (lang) => getDictionary(lang).account.business.figures.title, { robots: { index: false, follow: false } });
}

/**
 * A business's analytics (K-5-08, BIZ-04; 09 §5.10 "Analytics"): figures by period, compared with
 * the days before, each day's views, the ads by views beside their category, and the ads seen but
 * never contacted. Known only from the session, so it streams in Suspense; never indexed.
 */
export default async function FiguresPage({ params, searchParams }: PageProps<"/[lang]/account/business/figures">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const f = t.account.business.figures;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account/business")} className="inline-block text-sm text-primary underline">
        {f.back}
      </Link>
      <h1 className="text-2xl font-bold">{f.title}</h1>
      <p className="text-muted">{f.intro}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-11" />
            <Skeleton className="h-28" />
            <Skeleton className="h-24" />
            <Skeleton className="h-40" />
          </div>
        }
      >
        <Figures locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Figures({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  return <BusinessFiguresArea locale={locale} t={t} filters={figureFilters(await searchParams)} />;
}
