import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { ReportForm } from "@/components/chat/ReportForm";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { Icon } from "@/components/ui/Icon";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { adPath, parseAdSegment } from "@/lib/ads/url";
import { getAd } from "@/lib/api/ads";
import { getMe } from "@/lib/api/me";
import { getReportReasons } from "@/lib/api/reports";
import { signInPath } from "@/lib/auth/redirect";

// For a signed-in member only: never indexed.
export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * "Report this ad" (K-4-08, TRS-01, FR-T1): what is wrong with it, from the API's reasons for an
 * ad, and what will happen to the report. Its own page, like reporting a conversation, so it works
 * on any phone; the ad page links here the same for everyone and a guest signs in first. The
 * session is known only at request time: it streams in Suspense.
 */
export default function AdReportPage({ params }: PageProps<"/[lang]/ad/[ad]/report">) {
  return (
    <section className="mx-auto max-w-2xl space-y-4">
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <Skeleton className="h-10" />
            <Skeleton className="h-64" />
          </div>
        }
      >
        <Report params={params} />
      </Suspense>
    </section>
  );
}

async function Report({ params }: { params: Promise<{ lang: string; ad: string }> }) {
  const { lang: locale, ad: segment } = await params;
  if (!isLocale(locale)) notFound();
  const parsed = parseAdSegment(segment);
  if (!parsed) notFound();
  const t = getDictionary(locale);
  const [me, answer, reasons] = await Promise.all([getMe(locale), getAd(locale, parsed.id), getReportReasons(locale, "ad")]);

  if (answer.status === "missing") notFound();
  if (answer.status === "gone") {
    return (
      <Card className="space-y-3">
        <h1 className="text-xl font-bold">{t.ad.goneTitle}</h1>
        <p>{t.ad.goneText}</p>
        <ButtonLink href={localePath(locale, "")}>{t.ad.home}</ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok" || reasons === null || me.status === "unavailable") {
    return (
      <Banner tone="caution" role="alert">
        {t.ad.error}
      </Banner>
    );
  }

  const ad = answer.ad;
  const back = adPath(locale, ad.slug, ad.id);
  if (me.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.ad.reportSignIn}</p>
        <ButtonLink href={signInPath(locale, `${back}/report`)} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }

  return (
    <>
      <Link href={back} className="inline-flex min-h-11 items-center gap-1 text-sm text-primary underline">
        <Icon name="chevronLeft" className="size-4" />
        {t.ad.backToAd}
      </Link>
      <h1 className="text-xl font-bold">{fill(t.ad.reportTitle, { title: ad.title })}</h1>
      <p>{t.ad.reportIntro}</p>
      <Card>
        <ReportForm
          locale={locale}
          target="ad"
          id={ad.id}
          name={ad.seller.name ?? t.ad.unnamed}
          reasons={reasons}
          canBlock={false}
          back={back}
          t={{ ...t.chat, reportSentBody: t.ad.reportSentBody, back: t.ad.backToAd, network: t.errors.network, unknown: t.errors.unknown }}
        />
      </Card>
      <p className="text-sm text-muted">{t.chat.reportDanger}</p>
    </>
  );
}
