import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { SavedAds } from "@/components/favourites/SavedAds";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { getSavedAds } from "@/lib/api/favourites";
import { pageOf } from "@/lib/api/sellers";
import { signInPath } from "@/lib/auth/redirect";

// A member's own page: never indexed.
export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * Saved ads (K-4-11, BUY-01; 09 §3 /{lang}/favourites). Known only at request time (the session),
 * so the list streams in Suspense.
 */
export default function FavouritesPage({ params, searchParams }: PageProps<"/[lang]/favourites">) {
  return (
    <section className="mx-auto max-w-3xl space-y-4">
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <Skeleton className="h-10" />
            <Skeleton className="h-64" />
          </div>
        }
      >
        <Saved params={params} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Saved({ params, searchParams }: { params: Promise<{ lang: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const { lang } = await params;
  if (!isLocale(lang)) notFound();
  const t = getDictionary(lang);
  const answer = await getSavedAds(lang, pageOf((await searchParams).page));

  return (
    <>
      <h1 className="text-2xl font-bold">{t.favourites.title}</h1>
      {answer.status === "guest" ? (
        <Card className="space-y-4">
          <p>{t.favourites.guest}</p>
          <ButtonLink href={signInPath(lang, localePath(lang, "/favourites"))} size="lg" block>
            {t.account.signIn}
          </ButtonLink>
        </Card>
      ) : answer.status === "unavailable" ? (
        <Banner tone="caution" role="alert">
          {t.favourites.error}
        </Banner>
      ) : (
        <>
          <p className="text-muted">{t.favourites.intro}</p>
          <SavedAds page={answer.page} locale={lang} t={t} now={new Date()} />
        </>
      )}
    </>
  );
}
