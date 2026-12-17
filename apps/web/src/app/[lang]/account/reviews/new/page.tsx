import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { ReviewForm } from "@/components/reviews/ReviewForm";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { isUlid } from "@/lib/api/chat";
import { getReviewForm } from "@/lib/api/reviews";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/reviews/new">): Promise<Metadata> {
  return pageMetadata(params, "/account/reviews/new", (lang) => getDictionary(lang).reviews.form.pageTitle, { robots: { index: false, follow: false } });
}

/**
 * Writing a review of a seller about one ad (K-5-09): /{lang}/account/reviews/new?ad={id}. The API
 * says whether the member may, and why not; the form reads the session, so it streams in Suspense.
 */
export default async function NewReviewPage({ params, searchParams }: PageProps<"/[lang]/account/reviews/new">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account/reviews")} className="inline-block text-sm text-primary underline">
        {t.reviews.form.back}
      </Link>
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-12" />
            <Skeleton className="h-40" />
          </Card>
        }
      >
        <Form locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Form({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const f = t.reviews.form;
  const ad = (await searchParams).ad;
  const id = typeof ad === "string" && isUlid(ad) ? ad : null;
  const answer = id === null ? ({ status: "refused", message: f.cannot } as const) : await getReviewForm(locale, id);
  const back = localePath(locale, "/account/reviews");
  const here = `${localePath(locale, "/account/reviews/new")}?ad=${id ?? ""}`;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <h1 className="text-2xl font-bold">{f.pageTitle}</h1>
        <p>{t.reviews.mine.guest}</p>
        <ButtonLink href={signInPath(locale, here)} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok" || id === null) {
    return (
      <>
        <h1 className="text-2xl font-bold">{f.pageTitle}</h1>
        <Banner tone="caution" role="alert" title={answer.status === "refused" ? f.cannot : undefined}>
          {answer.status === "refused" ? answer.message : answer.status === "off" ? t.reviews.error : t.account.unavailable}
        </Banner>
      </>
    );
  }

  const { form } = answer;

  return (
    <>
      <h1 className="text-2xl font-bold [overflow-wrap:anywhere]">{fill(f.title, { name: form.seller.name ?? t.reviews.unnamed })}</h1>
      {form.ad ? <p className="text-muted [overflow-wrap:anywhere]">{fill(f.about, { title: form.ad.title })}</p> : null}
      <Card>
        <ReviewForm locale={locale} ad={id} offer={form} back={back} t={{ ...f, network: t.errors.network, unknown: t.errors.unknown }} />
      </Card>
    </>
  );
}
