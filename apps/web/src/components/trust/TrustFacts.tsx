import { Badge } from "@/components/ui/Badge";
import { cx } from "@/components/ui/cx";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";

/** How a member answers buyers (K-4-09): from the API, once there is enough to say. */
export type ReplyFacts = { speed: "hour" | "hours" | "day" | "days"; rate: number };

/** What the API says about a member wherever a buyer meets them (TRS-05). A fact left out is not drawn. */
export type Facts = {
  /** The name of their business, verified by staff from its papers (K-5-01); null: not a verified business. */
  verified_business?: string | null;
  phone_verified: boolean;
  /** Staff checked their identity paper (K-5-10): it says what was checked, never that they are safe. */
  id_checked?: boolean;
  member_since: string | null;
  new_member?: boolean;
  live_ads?: number;
  response?: ReplyFacts | null;
};

/**
 * A member's trust facts (K-4-09, TRS-05; 05 §E "facts, not a promise"), the same wherever a buyer
 * meets them: on the ad page, in the chat header, and on the seller's profile. A verified business
 * (K-5-01), a verified phone, a checked identity (K-5-10) and a new account are badges, with their icon as well as their colour; the rest are words:
 * since when they have an account, their live ads, and how they usually answer buyers.
 */
export function TrustFacts({ facts, locale, t, className }: { facts: Facts; locale: Locale; t: Dictionary; className?: string }) {
  const words = [
    facts.member_since ? fill(t.ad.memberSince, { date: formatDate(facts.member_since, locale) }) : null,
    facts.live_ads === undefined ? null : fill(t.ad.liveAds, { count: facts.live_ads }),
    facts.response ? replyText(facts.response, t) : null,
  ].filter((part): part is string => part !== null);

  return (
    <p className={cx("flex flex-wrap items-center gap-x-2 gap-y-1 text-sm", className)}>
      {facts.verified_business ? (
        <Badge tone="verified" icon="shield">
          {t.ad.verifiedBusiness}
        </Badge>
      ) : null}
      {facts.phone_verified ? <Badge tone="verified">{t.ad.phoneVerified}</Badge> : null}
      {facts.id_checked ? <Badge tone="verified">{t.ad.idChecked}</Badge> : null}
      {facts.new_member ? <Badge tone="caution">{t.chat.newMember}</Badge> : null}
      {words.map((part, index) => (
        <span key={part} className="text-muted">
          {index > 0 ? "· " : ""}
          {part}
        </span>
      ))}
    </p>
  );
}

/** "Usually replies within an hour · answers 90% of chats". */
export function replyText(response: ReplyFacts, t: Dictionary): string {
  return `${t.ad.replies[response.speed]} · ${fill(t.ad.replyRate, { rate: response.rate })}`;
}
