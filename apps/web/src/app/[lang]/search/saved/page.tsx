import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { PushSwitch } from "@/components/push/PushSwitch";
import { SavedSearchList } from "@/components/savedSearches/SavedSearchList";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { getSavedSearches } from "@/lib/api/savedSearches";
import { signInPath } from "@/lib/auth/redirect";

// A member's own page: never indexed.
export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * Saved searches (K-4-12, SRC-06, SRC-07; 09 §3 /{lang}/search/saved). Known only at request
 * time (the session), so the list streams in Suspense.
 */
export default function SavedSearchesPage({ params }: PageProps<"/[lang]/search/saved">) {
  return (
    <section className="mx-auto max-w-3xl space-y-4">
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <Skeleton className="h-10" />
            <Skeleton className="h-48" />
          </div>
        }
      >
        <Searches params={params} />
      </Suspense>
    </section>
  );
}

async function Searches({ params }: { params: Promise<{ lang: string }> }) {
  const { lang } = await params;
  if (!isLocale(lang)) notFound();
  const t = getDictionary(lang);
  const answer = await getSavedSearches(lang);

  return (
    <>
      <h1 className="text-2xl font-bold">{t.savedSearches.title}</h1>
      {answer.status === "guest" ? (
        <Card className="space-y-4">
          <p>{t.savedSearches.guest}</p>
          <ButtonLink href={signInPath(lang, localePath(lang, "/search/saved"))} size="lg" block>
            {t.account.signIn}
          </ButtonLink>
        </Card>
      ) : answer.status === "unavailable" ? (
        <Banner tone="caution" role="alert">
          {t.savedSearches.error}
        </Banner>
      ) : (
        <>
          <p className="text-muted">{t.savedSearches.intro}</p>
          <PushSwitch locale={lang} t={{ ...t.push, unknown: t.errors.unknown }} />
          <SavedSearchList searches={answer.searches} locale={lang} t={t} />
        </>
      )}
    </>
  );
}
