import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { CloseAccount } from "@/components/account/CloseAccount";
import { DataCopies } from "@/components/account/DataCopies";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getDataRequests } from "@/lib/api/dataRequests";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/data">): Promise<Metadata> {
  return pageMetadata(params, "/account/data", (lang) => getDictionary(lang).account.data.title, { robots: { index: false, follow: false } });
}

/**
 * Your data (K-4-18; 12 §3, 09 §5.8): a copy of what Marketeka keeps about the member, to download
 * for a few days, and closing the account. Both need a fresh code. What is kept and for how long
 * is in the privacy notice, linked at the top. The member's requests read the session, so they
 * stream in Suspense.
 */
export default async function DataPage({ params }: PageProps<"/[lang]/account/data">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const d = t.account.data;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account")} className="inline-block text-sm text-primary underline">
        {d.back}
      </Link>
      <h1 className="text-2xl font-bold">{d.title}</h1>
      <p className="text-muted">
        {d.intro}{" "}
        <Link href={localePath(lang, "/privacy")} className="text-primary underline">
          {d.notice}
        </Link>
      </p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-48" />
            <Skeleton className="h-56" />
          </div>
        }
      >
        <YourData locale={lang} t={t} />
      </Suspense>
    </section>
  );
}

async function YourData({ locale, t }: { locale: Locale; t: Dictionary }) {
  const answer = await getDataRequests(locale);
  const d = t.account.data;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{d.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/data"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {d.unavailable}
      </Banner>
    );
  }

  const errors = { network: t.errors.network, unknown: t.errors.unknown };
  const verify = { ...d.verify, neverShare: t.signIn.neverShare, ...errors };

  return (
    <>
      <Card className="space-y-4">
        <h2 className="text-lg font-semibold">{d.copy.title}</h2>
        <p className="text-sm text-muted">{fill(d.copy.intro, { days: answer.terms.export_days })}</p>
        <DataCopies locale={locale} initial={answer.requests} t={{ ...d.copy, verify, ...errors }} />
      </Card>

      <Card className="space-y-4">
        <h2 className="text-lg font-semibold">{d.close.title}</h2>
        <p className="text-sm text-muted">{fill(d.close.intro, { days: answer.terms.erase_days })}</p>
        <p className="text-sm text-muted">{d.close.kept}</p>
        <CloseAccount locale={locale} t={{ ...d.close, verify, ...errors }} />
      </Card>
    </>
  );
}
