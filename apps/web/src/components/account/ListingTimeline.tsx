import Link from "next/link";
import type { ReactNode } from "react";
import { cx } from "@/components/ui/cx";
import { Icon, type IconName } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate, formatDateTime } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import type { MyListing } from "@/lib/api/posting";

type State = "done" | "current" | "stopped";

const LOOK: Record<State, { icon: IconName; className: string }> = {
  done: { icon: "check", className: "bg-success-soft text-success" },
  current: { icon: "clock", className: "bg-primary-soft text-primary" },
  stopped: { icon: "alert", className: "bg-danger-soft text-danger" },
};

/**
 * Where an ad is (09 §5.5, after posting): Sent → In review → Live, or Returned / Removed with the
 * published rule and the reason staff gave (BR7). Each step says when; the review step says how
 * long review usually takes now. A move made by someone in the seller's business team says who.
 */
export function ListingTimeline({ listing, locale, t }: { listing: MyListing; locale: Locale; t: Dictionary["account"]["ad"] }) {
  const pending = listing.status === "pending_review";
  const decision = [...listing.history].reverse().find((change) => change.status === "returned" || change.status === "removed");
  const stopped = listing.status === "returned" || listing.status === "removed";
  const wasLive = listing.published_at !== null;
  const after: Partial<Record<MyListing["status"], string>> = { paused: t.paused, sold: t.sold, expired: t.expired };
  // Someone in the seller's business team made the latest move (K-5-05): say who.
  const last = listing.history[listing.history.length - 1];
  const byTeam = last && last.status === listing.status && last.by_team ? (last.by_team.name ? fill(t.byTeam, { name: last.by_team.name }) : t.byTeamUnnamed) : null;

  return (
    <ol className="space-y-4">
      <Step state="done" title={t.submitted}>
        {listing.submitted_at ? formatDateTime(listing.submitted_at, locale) : null}
      </Step>

      <Step state={pending ? "current" : "done"} title={t.inReview}>
        {pending ? (
          <>
            <p>{fill(listing.review.mode === "always_manual" ? t.reviewManual : t.reviewRisk, { minutes: listing.review.usual_minutes })}</p>
            <p>{t.later}</p>
          </>
        ) : null}
      </Step>

      {stopped && decision ? (
        <Step state="stopped" title={listing.status === "returned" ? t.returned : t.removed}>
          <p>{formatDateTime(decision.at, locale)}</p>
          {decision.rule_code ? (
            <p className="font-semibold">
              {fill(t.rule, { code: decision.rule_code })}
              {decision.rule ? `: ${decision.rule.title}` : null}
            </p>
          ) : null}
          {decision.reason ? <p>{decision.reason}</p> : null}
          {decision.rule ? <p className="text-muted">{decision.rule.explanation}</p> : null}
          {listing.status === "returned" && decision.rule?.fix_hint ? (
            <p>
              <span className="font-semibold">{t.fixHint}</span> {decision.rule.fix_hint}
            </p>
          ) : null}
          {decision.rule_code ? (
            <Link href={`${localePath(locale, "/rules")}#${decision.rule_code}`} className="text-primary underline">
              {fill(t.ruleLink, { code: decision.rule_code })}
            </Link>
          ) : null}
          {listing.status === "returned" ? <p className="text-muted">{t.fixHow}</p> : null}
        </Step>
      ) : wasLive ? (
        <Step state="done" title={t.live}>
          <p>{listing.published_at ? formatDateTime(listing.published_at, locale) : null}</p>
          {listing.status === "live" && listing.expires_at ? <p>{fill(t.runsUntil, { date: formatDate(listing.expires_at, locale) })}</p> : null}
          {after[listing.status] ? <p className="font-semibold">{after[listing.status]}</p> : null}
          {byTeam ? <p>{byTeam}</p> : null}
        </Step>
      ) : (
        <Step state={null} title={t.live} />
      )}
    </ol>
  );
}

function Step({ state, title, children }: { state: State | null; title: string; children?: ReactNode }) {
  const look = state ? LOOK[state] : null;

  return (
    <li className="flex gap-3" aria-current={state === "current" ? "step" : undefined}>
      <span className={cx("flex size-8 shrink-0 items-center justify-center rounded-full border border-line", look?.className ?? "text-muted")}>
        {look ? <Icon name={look.icon} className="size-4" /> : null}
      </span>
      <div className={cx("min-w-0 space-y-1 pt-1 text-sm", !state && "text-muted")}>
        <p className="text-base font-semibold">{title}</p>
        {children}
      </div>
    </li>
  );
}
