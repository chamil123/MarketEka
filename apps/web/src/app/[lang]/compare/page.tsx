import type { Metadata } from "next";
import { Suspense } from "react";
import { CompareFromDevice, CompareRemove } from "@/components/compare/CompareButton";
import { CompareTable } from "@/components/compare/CompareTable";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { getAd } from "@/lib/api/ads";
import { COMPARE_MAX, compareIds } from "@/lib/member/compare";

export async function generateMetadata({ params }: PageProps<"/[lang]/compare">): Promise<Metadata> {
  return pageMetadata(params, "/compare", (lang) => getDictionary(lang).compare.title, { robots: { index: false, follow: false } });
}

/**
 * Compare ads (K-5-15, BUY-02): up to 3 ads of one category side by side, named in the address
 * (`?ids=`), so the page can be opened again or sent to someone. Without ads in the address, the
 * visitor's own device says which they chose. The address is known only at request time, so the
 * table streams in Suspense. Never indexed: it is the visitor's own choice of ads.
 */
export default async function ComparePage({ params, searchParams }: PageProps<"/[lang]/compare">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-4xl space-y-4">
      <h1 className="text-2xl font-bold">{t.compare.title}</h1>
      <p className="text-muted">{t.compare.intro}</p>
      <Suspense
        fallback={
          <div aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-64" />
          </div>
        }
      >
        <Compared locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Compared({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const ids = compareIds((await searchParams).ids);
  if (ids.length === 0) return <CompareFromDevice locale={locale} t={t.compare} />;

  const answers = await Promise.all(ids.map((id) => getAd(locale, id)));
  const found = answers.flatMap((answer) => (answer.status === "ok" ? [answer.ad] : []));
  // One category, as the rows are its fields: the first ad's.
  const ads = found.filter((ad) => ad.category.slug === found[0].category.slug);

  if (ads.length === 0) return <p className="text-muted">{t.compare.empty}</p>;

  return (
    <>
      <CompareTable ads={ads} locale={locale} t={t} />
      {ads.length < COMPARE_MAX ? <p className="text-sm text-muted">{t.compare.addMore}</p> : null}
      <p>
        <CompareRemove ids={ids} locale={locale}>
          {t.compare.clear}
        </CompareRemove>
      </p>
    </>
  );
}
