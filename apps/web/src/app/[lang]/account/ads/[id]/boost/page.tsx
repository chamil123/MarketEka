import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { BoostCheckout } from "@/components/checkout/BoostCheckout";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { getBoostOffer } from "@/lib/api/orders";
import { signInPath } from "@/lib/auth/redirect";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * Boosting one of the member's live ads (K-6-07; 09 §5.5): the boosts on offer with their prices,
 * the member's free boosts and a promo code box (K-6-10), then the gateway's page. The ad's id and
 * the session are known only at request time, so everything sits inside Suspense.
 */
export default function BoostPage({ params }: PageProps<"/[lang]/account/ads/[id]/boost">) {
  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <Skeleton className="h-8 w-1/2" />
            <Skeleton className="h-24" />
            <Skeleton className="h-24" />
            <Skeleton className="h-11" />
          </Card>
        }
      >
        <Boost params={params} />
      </Suspense>
    </section>
  );
}

async function Boost({ params }: { params: Promise<{ lang: string; id: string }> }) {
  const { lang, id } = await params;
  if (!isLocale(lang)) notFound();
  const t = getDictionary(lang);
  const c = t.checkout;
  const answer = await getBoostOffer(lang, id);
  const back = (
    <Link href={localePath(lang, `/account/ads/${id}`)} className="inline-block text-sm text-primary underline">
      {c.back}
    </Link>
  );

  if (answer.status === "missing") notFound();
  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.post.signIn}</p>
        <ButtonLink href={signInPath(lang, localePath(lang, `/account/ads/${id}/boost`))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <>
        {back}
        <Banner tone="caution" role="alert">
          {answer.status === "paused" ? c.closed : c.unavailable}
        </Banner>
      </>
    );
  }

  const offer = answer.value;

  return (
    <>
      {back}
      <h1 className="text-2xl font-bold">{c.title}</h1>
      <p className="font-semibold">{offer.ad.title}</p>
      <p className="text-muted">{c.intro}</p>
      {offer.ad.live ? (
        <Card>
          <BoostCheckout locale={lang} offer={offer} now={new Date().getTime()} t={{ ...c, network: t.errors.network, unknown: t.errors.unknown }} />
        </Card>
      ) : (
        <Banner tone="caution" role="status">
          {c.notLive}
        </Banner>
      )}
    </>
  );
}
