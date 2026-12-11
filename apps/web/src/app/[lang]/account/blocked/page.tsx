import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { BlockedList } from "@/components/account/BlockedList";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getBlocks } from "@/lib/api/blocks";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/blocked">): Promise<Metadata> {
  return pageMetadata(params, "/account/blocked", (lang) => getDictionary(lang).account.blocked.title, { robots: { index: false, follow: false } });
}

/**
 * Blocked members (K-4-07): the members this member blocked in chat, to unblock one without
 * opening the conversation. The list reads the session, so it streams in Suspense.
 */
export default async function BlockedPage({ params }: PageProps<"/[lang]/account/blocked">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const b = t.account.blocked;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account")} className="inline-block text-sm text-primary underline">
        {t.account.data.back}
      </Link>
      <h1 className="text-2xl font-bold">{b.title}</h1>
      <p className="text-muted">{b.intro}</p>
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-12" />
            <Skeleton className="h-12" />
          </Card>
        }
      >
        <Blocked locale={lang} t={t} />
      </Suspense>
    </section>
  );
}

async function Blocked({ locale, t }: { locale: Locale; t: Dictionary }) {
  const answer = await getBlocks(locale);

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.account.blocked.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/blocked"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.account.unavailable}
      </Banner>
    );
  }

  return (
    <Card>
      <BlockedList locale={locale} initial={answer.blocked} t={{ ...t.account.blocked, network: t.errors.network, unknown: t.errors.unknown }} />
    </Card>
  );
}
