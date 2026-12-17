import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import type { BusinessAccount } from "@/lib/api/business";

/** Where the verification stands, in plain words; a refusal says why and what to do (K-5-01). */
export function BusinessStatus({ account, locale, t }: { account: BusinessAccount; locale: Locale; t: Dictionary }) {
  const b = t.account.business;
  const { business, verification } = account;
  if (business === null || verification === null) return null;
  const name = business.name;
  const state = business.verification;
  if (state === "none") return null;

  return (
    <Card className="space-y-3">
      <p className="flex flex-wrap items-center gap-2">
        <span className="text-lg font-semibold">{name}</span>
        {state === "verified" ? (
          <Badge tone="verified" icon="shield">
            {t.ad.verifiedBusiness}
          </Badge>
        ) : null}
      </p>
      <p>{fill(b.status[state], { name })}</p>
      <p className="text-sm text-muted">
        {fill(b.sentOn, { date: formatDate(verification.sent_at, locale) })}
        {verification.decided_at ? ` · ${fill(b.checkedOn, { date: formatDate(verification.decided_at, locale) })}` : null}
      </p>
      {state === "rejected" && verification.reason ? (
        <Banner tone="caution" title={verification.reason.label}>
          <span className="font-semibold">{b.whatToDo}:</span> {verification.reason.help}
        </Banner>
      ) : null}
      {state === "rejected" && verification.note ? (
        <div className="space-y-1">
          <h2 className="text-sm font-semibold">{b.staffNote}</h2>
          <p className="whitespace-pre-line text-sm">{verification.note}</p>
        </div>
      ) : null}
    </Card>
  );
}

/**
 * The business whose team the member sells in (K-5-02): its name, whether it is verified, their
 * role, and the way to the team (where they may leave it).
 */
export function Membership({ membership, locale, t }: { membership: NonNullable<BusinessAccount["membership"]>; locale: Locale; t: Dictionary }) {
  const m = t.account.business.member;

  return (
    <Card className="space-y-4">
      <div className="space-y-1">
        <h2 className="text-lg font-semibold">{m.title}</h2>
        <p className="text-sm text-muted">{m.intro}</p>
      </div>
      <dl className="grid gap-4 sm:grid-cols-2">
        <div className="min-w-0 space-y-1">
          <dt className="text-sm text-muted">{m.business}</dt>
          <dd className="flex flex-wrap items-center gap-2 text-lg">
            <span className="break-words">{membership.business}</span>
            {membership.verified ? (
              <Badge tone="verified" icon="shield">
                {t.ad.verifiedBusiness}
              </Badge>
            ) : null}
          </dd>
        </div>
        <div className="space-y-1">
          <dt className="text-sm text-muted">{m.role}</dt>
          <dd className="text-lg">{membership.role_label}</dd>
        </div>
      </dl>
      <ButtonLink href={localePath(locale, "/account/business/team")} variant="secondary">
        {m.open}
      </ButtonLink>
    </Card>
  );
}
