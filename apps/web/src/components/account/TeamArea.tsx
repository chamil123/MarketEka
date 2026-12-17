import Link from "next/link";
import type { ReactNode } from "react";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { getTeam, type TeamAnswer } from "@/lib/api/business";
import { signInPath } from "@/lib/auth/redirect";
import { InviteForm, LeaveTeam, SentInvitations, TeamMembers, type TeamText } from "./Team";

/** Reads the member's team (the session's), then draws it. Render inside <Suspense>. */
export async function TeamArea({ locale, t }: { locale: Locale; t: Dictionary }) {
  return <TeamScreen answer={await getTeam(locale)} locale={locale} t={t} />;
}

/**
 * The team page's body (K-5-02). The owner: who is in the team, each with a role to change and a
 * way to remove them; the invitation form while the business is verified and the team has room;
 * the invitations waiting. A team member: the business, their role, the team, and "Leave".
 */
export function TeamScreen({ answer, locale, t }: { answer: TeamAnswer; locale: Locale; t: Dictionary }) {
  const b = t.account.business;
  const text: TeamText = { ...b.team, network: t.errors.network, unknown: t.errors.unknown, phoneInvalid: t.signIn.phoneInvalid };

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{b.team.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/business/team"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status === "none") {
    return (
      <Card className="space-y-4">
        <p>{b.team.none}</p>
        <ButtonLink href={localePath(locale, "/account/business")} variant="secondary" block>
          {b.team.apply}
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

  const { team } = answer;

  return (
    <>
      <Card className="space-y-4">
        <dl className="grid gap-4 sm:grid-cols-2">
          <Fact label={b.team.business}>
            <span className="flex flex-wrap items-center gap-2">
              <span className="break-words">{team.business.name}</span>
              {team.business.verified ? (
                <Badge tone="verified" icon="shield">
                  {t.ad.verifiedBusiness}
                </Badge>
              ) : null}
            </span>
          </Fact>
          <Fact label={b.team.yourRole}>{team.role_label}</Fact>
        </dl>
        {team.business.shop ? (
          <Link href={localePath(locale, `/shop/${team.business.shop}`)} className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline">
            {team.can_manage ? b.shop.view : b.invitations.shop}
          </Link>
        ) : null}
      </Card>

      <Section title={b.team.members}>
        <TeamMembers locale={locale} team={team} t={text} />
      </Section>

      {team.can_manage ? (
        <>
          <Section title={b.team.invite.title} intro={fill(b.team.invite.intro, { days: team.invitation_days })}>
            {team.can_invite ? (
              <InviteForm locale={locale} team={team} t={text} />
            ) : (
              // The shop page is there while the business is verified and open: then only room is lacking.
              <Banner tone="info">{team.business.shop ? fill(b.team.invite.full, { max: team.max_members }) : b.team.invite.notVerified}</Banner>
            )}
          </Section>
          <Section title={b.team.waiting.title}>
            <SentInvitations locale={locale} invitations={team.invitations} t={text} />
          </Section>
        </>
      ) : null}

      <Section title={b.team.roles}>
        <dl className="space-y-3">
          {team.roles.map((role) => (
            <div key={role.value} className="space-y-0.5">
              <dt className="font-semibold">{role.label}</dt>
              <dd className="text-sm text-muted">{role.help}</dd>
            </div>
          ))}
        </dl>
      </Section>

      {team.can_manage ? null : (
        <Section title={b.team.leave} intro={b.team.leaveIntro}>
          <LeaveTeam locale={locale} business={team.business.name} t={text} />
        </Section>
      )}
    </>
  );
}

function Section({ title, intro, children }: { title: string; intro?: string; children: ReactNode }) {
  return (
    <Card className="space-y-4">
      <div className="space-y-1">
        <h2 className="text-lg font-semibold">{title}</h2>
        {intro ? <p className="text-sm text-muted">{intro}</p> : null}
      </div>
      {children}
    </Card>
  );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="min-w-0 space-y-1">
      <dt className="text-sm text-muted">{label}</dt>
      <dd className="text-lg">{children}</dd>
    </div>
  );
}
