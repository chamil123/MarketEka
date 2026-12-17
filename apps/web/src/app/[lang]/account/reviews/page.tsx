import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { MyReviewsArea } from "@/components/reviews/MyReviewsArea";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getMyReviews } from "@/lib/api/reviews";
import { pageOf } from "@/lib/api/sellers";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/reviews">): Promise<Metadata> {
  return pageMetadata(params, "/account/reviews", (lang) => getDictionary(lang).reviews.mine.title, { robots: { index: false, follow: false } });
}

/**
 * The member's reviews (K-5-09): sellers to review, reviews written, and reviews of their ads with
 * their answers. It reads the session, so the list streams in Suspense.
 */
export default async function MyReviewsPage({ params, searchParams }: PageProps<"/[lang]/account/reviews">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account")} className="inline-block text-sm text-primary underline">
        {t.account.data.back}
      </Link>
      <h1 className="text-2xl font-bold">{t.reviews.mine.title}</h1>
      <p className="text-muted">{t.reviews.mine.intro}</p>
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-24" />
            <Skeleton className="h-24" />
          </Card>
        }
      >
        <Reviews locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Reviews({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const pageNo = pageOf((await searchParams).page);
  const answer = await getMyReviews(locale, pageNo);

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.reviews.mine.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/reviews"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {answer.status === "off" ? t.reviews.error : t.account.unavailable}
      </Banner>
    );
  }

  return <MyReviewsArea mine={answer.mine} received={answer.received} pageNo={pageNo} locale={locale} t={t} />;
}
