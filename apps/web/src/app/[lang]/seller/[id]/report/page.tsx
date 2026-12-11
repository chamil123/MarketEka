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
import { isUlid } from "@/lib/api/chat";
import { getMe } from "@/lib/api/me";
import { getReportReasons } from "@/lib/api/reports";
import { getSeller } from "@/lib/api/sellers";
import { signInPath } from "@/lib/auth/redirect";

// For a signed-in member only: never indexed.
export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * "Report this member" from their profile (K-2-13, TRS-01): what they did, from the API's reasons
 * for a member, with the same form as for a conversation or an ad, never a block. A guest signs in
 * first. The session is known only at request time: it streams in Suspense.
 */
export default function SellerReportPage({ params }: PageProps<"/[lang]/seller/[id]/report">) {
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

async function Report({ params }: { params: Promise<{ lang: string; id: string }> }) {
  const { lang: locale, id } = await params;
  if (!isLocale(locale) || !isUlid(id)) notFound();
  const t = getDictionary(locale);
  const [me, answer, reasons] = await Promise.all([getMe(locale), getSeller(locale, id, 1), getReportReasons(locale, "member")]);

  if (answer.status === "missing") notFound();
  if (answer.status !== "ok" || reasons === null || me.status === "unavailable") {
    return (
      <Banner tone="caution" role="alert">
        {t.seller.error}
      </Banner>
    );
  }

  const seller = answer.seller;
  const back = localePath(locale, `/seller/${seller.id}`);
  const name = seller.name ?? t.ad.unnamed;
  if (me.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.seller.reportSignIn}</p>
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
        {t.seller.backToProfile}
      </Link>
      <h1 className="text-xl font-bold">{fill(t.seller.reportTitle, { name })}</h1>
      <p>{t.seller.reportIntro}</p>
      <Card>
        <ReportForm
          locale={locale}
          target="member"
          id={seller.id}
          name={name}
          reasons={reasons}
          canBlock={false}
          back={back}
          t={{ ...t.chat, reportSentBody: t.seller.reportSentBody, back: t.seller.backToProfile, network: t.errors.network, unknown: t.errors.unknown }}
        />
      </Card>
      <p className="text-sm text-muted">{t.chat.reportDanger}</p>
    </>
  );
}
