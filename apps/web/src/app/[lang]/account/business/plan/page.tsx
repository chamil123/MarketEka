import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { PlanCheckout } from "@/components/checkout/PlanCheckout";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getPlanOffer } from "@/lib/api/orders";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/business/plan">): Promise<Metadata> {
  return pageMetadata(params, "/account/business/plan", (lang) => getDictionary(lang).checkout.plan.title, { robots: { index: false, follow: false } });
}

/**
 * Buying a plan for the member's verified business (K-6-09, PAY-04; 09 §5.8): the plans with
 * their prices, when a new one starts, a promo code box (K-6-10), then the gateway's page. The
 * session is known only at request time, so the offer streams in Suspense.
 */
export default async function PlanPage({ params }: PageProps<"/[lang]/account/business/plan">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const p = t.checkout.plan;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account/business")} className="inline-block text-sm text-primary underline">
        {p.back}
      </Link>
      <h1 className="text-2xl font-bold">{p.title}</h1>
      <p className="text-muted">{p.intro}</p>
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-24" />
            <Skeleton className="h-24" />
            <Skeleton className="h-11" />
          </Card>
        }
      >
        <Plans locale={lang} t={t} />
      </Suspense>
    </section>
  );
}

async function Plans({ locale, t }: { locale: Locale; t: Dictionary }) {
  const answer = await getPlanOffer(locale);
  const c = t.checkout;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.account.business.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/business/plan"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    const message = answer.status === "missing" ? c.plan.notBusiness : answer.status === "paused" ? c.plan.closed : c.plan.unavailable;
    return (
      <Banner tone="caution" role={answer.status === "missing" ? "status" : "alert"}>
        {message}
      </Banner>
    );
  }

  const offer = answer.value;

  return (
    <>
      <p className="font-semibold">{fill(c.plan.now, { name: offer.plan.name })}</p>
      <Card>
        <PlanCheckout locale={locale} offer={offer} now={new Date().getTime()} t={{ ...c, network: t.errors.network, unknown: t.errors.unknown }} />
      </Card>
    </>
  );
}
