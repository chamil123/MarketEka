import Link from "next/link";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import type { BusinessPlan } from "@/lib/api/business";

/**
 * A verified business's plan (K-6-09; 09 §5.8 "plan and renewal date"): which, until when, how it
 * came (the launch offer, D11), and the live ads it allows once limits apply (none at launch,
 * BR2). Plans never renew by themselves (MR3). While members can buy (`member_checkout`), a link
 * to buy the next period (K-6-09).
 */
export function BusinessPlanCard({ plan, locale, t, buy = false }: { plan: BusinessPlan; locale: Locale; t: Dictionary; buy?: boolean }) {
  const p = t.account.business.plan;

  return (
    <Card className="space-y-2" aria-labelledby="business-plan">
      <h2 id="business-plan" className="text-lg font-semibold">
        {p.title}
      </h2>
      <p>
        <span className="font-semibold">{plan.name}</span>
        {" · "}
        {plan.until ? fill(p.until, { date: formatDate(plan.until, locale) }) : p.free}
      </p>
      {plan.offer === "launch_offer" ? <p>{p.launchOffer}</p> : plan.offer === "staff_grant" ? <p>{p.given}</p> : null}
      {plan.booked_until ? <p className="text-sm text-muted">{fill(p.bookedUntil, { date: formatDate(plan.booked_until, locale) })}</p> : null}
      <p>{plan.limits ? fill(p.liveAds, { count: plan.features.live_ads }) : p.noLimit}</p>
      <p className="text-sm text-muted">{p.noRenewal}</p>
      {buy ? (
        <ButtonLink href={localePath(locale, "/account/business/plan")} variant="secondary">
          {t.checkout.plan.buy}
        </ButtonLink>
      ) : null}
      <Link href={localePath(locale, "/pricing")} className="inline-flex min-h-11 items-center text-primary underline">
        {p.prices}
      </Link>
    </Card>
  );
}
