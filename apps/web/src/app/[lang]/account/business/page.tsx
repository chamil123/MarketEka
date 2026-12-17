import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { BusinessApplication } from "@/components/account/BusinessApplication";
import { BusinessPlanCard } from "@/components/account/BusinessPlanCard";
import { BusinessStatus, Membership } from "@/components/account/BusinessStatus";
import { LeadsOverview } from "@/components/account/LeadsArea";
import { ShopForm } from "@/components/account/ShopForm";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getBusinessAccount, getBusinessPlan } from "@/lib/api/business";
import { getSiteMeta } from "@/lib/api/meta";
import { getDistricts } from "@/lib/api/places";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/business">): Promise<Metadata> {
  return pageMetadata(params, "/account/business", (lang) => getDictionary(lang).account.business.title, { robots: { index: false, follow: false } });
}

/**
 * Business account (K-5-01, BIZ-01; 09 §5.8): where the member's business verification stands,
 * the reason and what to do when staff could not verify it, and the form to apply or send new
 * papers. How the photos are kept is said before they are sent. A verified business sees its plan
 * (K-6-09), writes its shop page (K-5-03) and manages its team (K-5-02); a team member sees the
 * business they sell for and their role. Everyone in a verified business's team sees the lead
 * inbox's overview and the way to it (K-5-04). The member's account reads the session, so it
 * streams in Suspense.
 */
export default async function BusinessPage({ params }: PageProps<"/[lang]/account/business">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const b = t.account.business;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account")} className="inline-block text-sm text-primary underline">
        {b.back}
      </Link>
      <h1 className="text-2xl font-bold">{b.title}</h1>
      <p className="text-muted">{b.intro}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-32" />
            <Skeleton className="h-96" />
          </div>
        }
      >
        <YourBusiness locale={lang} t={t} />
      </Suspense>
    </section>
  );
}

async function YourBusiness({ locale, t }: { locale: Locale; t: Dictionary }) {
  const answer = await getBusinessAccount(locale);
  const b = t.account.business;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{b.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/business"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {answer.status === "closed" ? b.closed : b.unavailable}
      </Banner>
    );
  }

  const { account } = answer;
  const verified = account.business?.verification === "verified";
  // A verified business has a plan (K-6-09): Business Free, or the launch offer's; and a shop page
  // (K-5-03) while it is open, whose towns come from the same lists as posting.
  const [plan, districts, meta] = await Promise.all([verified ? getBusinessPlan(locale) : null, account.shop ? getDistricts(locale) : [], getSiteMeta(locale)]);
  const s = b.shop;

  return (
    <>
      <BusinessStatus account={account} locale={locale} t={t} />
      {account.membership ? <Membership membership={account.membership} locale={locale} t={t} /> : null}
      {plan ? <BusinessPlanCard plan={plan} locale={locale} t={t} buy={meta.features.member_checkout === true} /> : null}
      {account.leads ? (
        // The lead inbox (K-5-04), for everyone in a verified business's team.
        <Card className="space-y-4">
          <div className="space-y-1">
            <h2 className="text-lg font-semibold">{b.leadsCard.title}</h2>
            <p className="text-sm text-muted">{b.leadsCard.intro}</p>
          </div>
          <LeadsOverview summary={account.leads} t={b.leads} />
          <ButtonLink href={localePath(locale, "/account/business/leads")} variant={account.leads.unanswered > 0 ? "primary" : "secondary"}>
            {b.leadsCard.open}
          </ButtonLink>
        </Card>
      ) : null}
      {account.leads ? (
        // The team's tools for its ads (K-5-05): for the same people as the lead inbox.
        <Card className="space-y-3">
          <h2 className="text-lg font-semibold">{b.adsCard.title}</h2>
          <p className="text-sm text-muted">{b.adsCard.intro}</p>
          <ButtonLink href={localePath(locale, "/account/business/ads")} variant="secondary">
            {b.adsCard.open}
          </ButtonLink>
        </Card>
      ) : null}
      {account.leads ? (
        // Analytics (K-5-08): for the same people as the team's ads.
        <Card className="space-y-3">
          <h2 className="text-lg font-semibold">{b.figuresCard.title}</h2>
          <p className="text-sm text-muted">{b.figuresCard.intro}</p>
          <ButtonLink href={localePath(locale, "/account/business/figures")} variant="secondary">
            {b.figuresCard.open}
          </ButtonLink>
        </Card>
      ) : null}
      {account.leads ? (
        // Stock files (K-5-06): for the same people as the team's ads.
        <Card className="space-y-3">
          <h2 className="text-lg font-semibold">{b.importCard.title}</h2>
          <p className="text-sm text-muted">{b.importCard.intro}</p>
          <ButtonLink href={localePath(locale, "/account/business/imports")} variant="secondary">
            {b.importCard.open}
          </ButtonLink>
        </Card>
      ) : null}
      {verified ? (
        <Card className="space-y-3">
          <h2 className="text-lg font-semibold">{b.teamCard.title}</h2>
          <p className="text-sm text-muted">{b.teamCard.intro}</p>
          <ButtonLink href={localePath(locale, "/account/business/team")} variant="secondary">
            {b.teamCard.open}
          </ButtonLink>
        </Card>
      ) : null}
      {account.shop ? (
        <Card className="space-y-4">
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="text-lg font-semibold">{s.title}</h2>
            <Link href={localePath(locale, account.shop.path)} className="ms-auto inline-flex min-h-11 items-center text-sm font-semibold text-primary underline">
              {s.view}
            </Link>
          </div>
          <p className="text-sm text-muted">{s.intro}</p>
          <ShopForm locale={locale} shop={account.shop} districts={districts} t={{ ...s, days: t.shop.days, network: t.errors.network, unknown: t.errors.unknown }} />
        </Card>
      ) : null}
      {account.can_apply ? (
        <Card className="space-y-4">
          <p className="text-sm text-muted">{b.privacy}</p>
          <BusinessApplication locale={locale} account={account} again={account.verification !== null} t={{ ...b.form, network: t.errors.network, unknown: t.errors.unknown }} />
        </Card>
      ) : null}
    </>
  );
}
