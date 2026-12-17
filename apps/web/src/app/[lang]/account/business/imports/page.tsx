import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { ImportResult, StockImport, type ImportCategory, type StockImportText } from "@/components/account/StockImport";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getImports } from "@/lib/api/business";
import { isUlid } from "@/lib/api/chat";
import { getCategoryTree } from "@/lib/api/posting";
import { serverApi } from "@/lib/api/server";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/business/imports">): Promise<Metadata> {
  return pageMetadata(params, "/account/business/imports", (lang) => getDictionary(lang).account.business.imports.title, { robots: { index: false, follow: false } });
}

/**
 * A business's stock files (K-5-06, LST-12; 09 §5.10): ads for one category from a CSV or Excel
 * file, every row checked first, then a draft of each right row for the member to finish with
 * photos. `?file=` opens one of the member's earlier files with its rows. Known only from the
 * session, so it streams in Suspense; never indexed.
 */
export default async function ImportsPage({ params, searchParams }: PageProps<"/[lang]/account/business/imports">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const i = t.account.business.imports;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account/business")} className="inline-block text-sm text-primary underline">
        {i.back}
      </Link>
      <h1 className="text-2xl font-bold">{i.title}</h1>
      <p className="text-muted">{i.intro}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-40" />
            <Skeleton className="h-24" />
          </div>
        }
      >
        <Imports locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

function text(t: Dictionary): StockImportText {
  return { ...t.account.business.imports, adTypes: t.post.adTypes, network: t.errors.network, unknown: t.errors.unknown };
}

async function Imports({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const i = t.account.business.imports;
  const answer = await getImports(locale);
  const query = await searchParams;
  const file = typeof query.file === "string" && isUlid(query.file) ? query.file : null;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{i.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/business/imports"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status === "none" || answer.status === "notVerified") {
    return (
      <Card className="space-y-4">
        <p>{answer.status === "none" ? i.none : i.notVerified}</p>
        <ButtonLink href={localePath(locale, "/account/business")} variant="secondary" block>
          {i.account}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {answer.status === "closed" ? t.account.business.closed : t.account.business.unavailable}
      </Banner>
    );
  }

  if (file) {
    const api = await serverApi(locale);
    const { data } = await api.GET("/me/business/imports/{id}", { params: { path: { id: file } }, signal: AbortSignal.timeout(5000) }).catch(() => ({ data: undefined }));
    if (data) return <ImportResult job={data.data} locale={locale} t={text(t)} />;
  }

  const tree = await getCategoryTree(locale);
  const categories: ImportCategory[] = tree.flatMap((top) =>
    top.children
      .filter((child) => child.ad_types.length > 0)
      .map((child) => ({ slug: child.slug, name: `${top.name} › ${child.name}`, adTypes: child.ad_types })),
  );

  return (
    <div className="space-y-6">
      <StockImport categories={categories} locale={locale} t={text(t)} />
      <section className="space-y-3">
        <h2 className="text-lg font-semibold">{i.recent}</h2>
        {answer.jobs.length === 0 ? (
          <p className="text-sm text-muted">{i.noFiles}</p>
        ) : (
          <ul className="space-y-2">
            {answer.jobs.map((job) => (
              <li key={job.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-line p-3 text-sm">
                <span className="font-semibold">{job.file_name}</span>
                <span className="text-muted">{job.category.path.join(" › ")}</span>
                <span className="text-muted">{fill(i.uploaded, { date: job.uploaded_at ? formatDate(job.uploaded_at, locale) : "" })}</span>
                <span>{job.status === "imported" ? fill(i.statusImported, { count: job.created }) : i.statusChecked}</span>
                <Link href={`${localePath(locale, "/account/business/imports")}?file=${job.id}`} className="ms-auto inline-flex min-h-11 items-center text-primary underline">
                  {i.view}
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
