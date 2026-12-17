import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { IdentityCheckForm } from "@/components/account/IdentityCheckForm";
import { IdentityCheckStatus } from "@/components/account/IdentityCheckStatus";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getIdentityCheck } from "@/lib/api/identity";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/identity">): Promise<Metadata> {
  return pageMetadata(params, "/account/identity", (lang) => getDictionary(lang).account.identity.title, { robots: { index: false, follow: false } });
}

/**
 * The optional identity check (K-5-10, ACC-08): what it is and what it is not, where the member's
 * check stands, the reason and what to do after a refusal, and the form. How the photo is kept is
 * said before it is sent. The member's check reads the session, so it streams in Suspense.
 */
export default async function IdentityPage({ params }: PageProps<"/[lang]/account/identity">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const i = t.account.identity;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account")} className="inline-block text-sm text-primary underline">
        {i.back}
      </Link>
      <h1 className="text-2xl font-bold">{i.title}</h1>
      <p className="text-muted">{i.intro}</p>
      <p className="text-sm text-muted">{i.meaning}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-24" />
            <Skeleton className="h-80" />
          </div>
        }
      >
        <YourCheck locale={lang} t={t} />
      </Suspense>
    </section>
  );
}

async function YourCheck({ locale, t }: { locale: Locale; t: Dictionary }) {
  const answer = await getIdentityCheck(locale);
  const i = t.account.identity;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{i.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/identity"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {answer.status === "closed" ? i.closed : i.unavailable}
      </Banner>
    );
  }

  const { check } = answer;

  return (
    <>
      <IdentityCheckStatus check={check} locale={locale} t={t} />
      {check.can_apply ? (
        <Card className="space-y-4">
          <p className="text-sm text-muted">{i.privacy}</p>
          <IdentityCheckForm locale={locale} check={check} again={check.check !== null} t={{ ...i.form, network: t.errors.network, unknown: t.errors.unknown }} />
        </Card>
      ) : null}
    </>
  );
}
