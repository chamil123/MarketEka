"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState, useTransition } from "react";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { SelectField, TextField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import type { ReceivedInvitation, SentInvitation, Team, TeamMember } from "@/lib/api/business";
import { describeFailure, isApiError } from "@/lib/api/errors";
import { parseMobile } from "@/lib/auth/phone";

type Errors = { network: string; unknown: string };
export type TeamText = Dictionary["account"]["business"]["team"] & Errors & { phoneInvalid: string };
export type InvitationsText = Dictionary["account"]["business"]["invitations"] & Errors;

type InvitableRole = "manager" | "agent";
type Call = (api: ReturnType<typeof browserApi>) => Promise<{ error?: unknown; response: Response }>;

/**
 * The people in a business's team (K-5-02), the owner first: name, masked number, role and when
 * they joined. The owner (`manage`) gives the others another role or removes them, after a
 * question; nobody can change or remove the owner.
 */
export function TeamMembers({ locale, team, t }: { locale: Locale; team: Team; t: TeamText }) {
  const roles = team.roles.filter((role) => role.value !== "owner");

  return (
    <ul className="divide-y divide-line">
      {team.members.map((member) => (
        <MemberRow key={member.id} locale={locale} member={member} roles={roles} manage={team.can_manage && member.role !== "owner"} t={t} />
      ))}
    </ul>
  );
}

function MemberRow({ locale, member, roles, manage, t }: { locale: Locale; member: TeamMember; roles: Team["roles"]; manage: boolean; t: TeamText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [role, setRole] = useState(member.role);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const name = member.name ?? t.unnamed;

  async function saveRole() {
    if (role === "owner") return;
    setBusy(true);
    setError(null);
    try {
      const { error: body, response } = await api.PATCH("/me/business/team/{member}", { params: { path: { member: member.id } }, body: { role } });
      if (response.ok) {
        toast(t.roleSaved, "success");
        router.refresh();
      } else {
        setError(describeFailure(body, t.unknown).message);
      }
    } catch {
      setError(t.network);
    }
    setBusy(false);
  }

  return (
    <li className="space-y-3 py-3">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0 space-y-0.5">
          <p className="flex flex-wrap items-center gap-2 font-semibold">
            <span className="break-words">{name}</span>
            {member.you ? <Badge tone="verified">{t.you}</Badge> : null}
          </p>
          <p className="text-sm text-muted">
            {[member.phone, member.joined_at ? fill(t.joined, { date: formatDate(member.joined_at, locale) }) : null].filter(Boolean).join(" · ")}
          </p>
        </div>
        {manage ? null : <Badge>{member.role_label}</Badge>}
      </div>
      {manage ? (
        <div className="space-y-3">
          <div className="flex flex-wrap items-end gap-2">
            <div className="min-w-0 flex-1 basis-48">
              <SelectField id={`team-role-${member.id}`} label={fill(t.roleOf, { name })} value={role} onChange={(event) => setRole(event.target.value as InvitableRole)}>
                {roles.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </SelectField>
            </div>
            {role !== member.role ? (
              <Button busy={busy} onClick={() => void saveRole()}>
                {t.saveRole}
              </Button>
            ) : null}
          </div>
          {error ? (
            <Banner tone="danger" role="alert">
              {error}
            </Banner>
          ) : null}
          <AskFirst
            locale={locale}
            label={t.remove}
            question={fill(t.removeQuestion, { name })}
            confirmLabel={t.removeConfirm}
            busyLabel={t.removing}
            cancelLabel={t.cancel}
            done={t.removed}
            t={t}
            call={(client) => client.DELETE("/me/business/team/{member}", { params: { path: { member: member.id } } })}
          />
        </div>
      ) : null}
    </li>
  );
}

/**
 * Inviting someone to the team by their Sri Lankan mobile number, as a manager or an agent. The
 * answer is the same whether or not the number has an account, and the form says so: nothing tells
 * the owner who holds a number.
 */
export function InviteForm({ locale, team, t }: { locale: Locale; team: Team; t: TeamText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const roles = team.roles.filter((role) => role.value !== "owner");
  const [phone, setPhone] = useState("");
  const [role, setRole] = useState<InvitableRole>("agent");
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [general, setGeneral] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const i = t.invite;

  async function send() {
    setErrors({});
    setGeneral(null);
    if (parseMobile(phone) === null) {
      setErrors({ phone: t.phoneInvalid });
      return;
    }
    setBusy(true);
    try {
      const { error, response } = await api.POST("/me/business/team/invitations", { body: { phone, role } });
      if (response.ok) {
        toast(i.sent, "success");
        setPhone("");
        router.refresh();
      } else if (isApiError(error) && error.error.fields) {
        setErrors(Object.fromEntries(Object.entries(error.error.fields).map(([key, messages]) => [key, messages[0] ?? ""])));
      } else {
        setGeneral(describeFailure(error, t.unknown).message);
      }
    } catch {
      setGeneral(t.network);
    }
    setBusy(false);
  }

  return (
    <form
      noValidate
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        if (!busy) void send();
      }}
    >
      {general ? (
        <Banner tone="danger" role="alert">
          {general}
        </Banner>
      ) : null}
      <TextField
        id="team-phone"
        type="tel"
        inputMode="tel"
        autoComplete="off"
        label={i.phone}
        hint={i.phoneHint}
        error={errors.phone}
        value={phone}
        onChange={(event) => setPhone(event.target.value)}
      />
      <SelectField
        id="team-role"
        label={i.role}
        hint={roles.find((option) => option.value === role)?.help}
        error={errors.role}
        value={role}
        onChange={(event) => setRole(event.target.value as InvitableRole)}
      >
        {roles.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </SelectField>
      <Button type="submit" busy={busy} block>
        {busy ? i.sending : i.send}
      </Button>
    </form>
  );
}

/** The owner's invitations waiting for an answer, by masked number; each may be cancelled. */
export function SentInvitations({ locale, invitations, t }: { locale: Locale; invitations: SentInvitation[]; t: TeamText }) {
  const w = t.waiting;
  if (invitations.length === 0) return <p className="text-muted">{w.none}</p>;

  return (
    <ul className="divide-y divide-line">
      {invitations.map((invitation) => (
        <li key={invitation.id} className="space-y-2 py-3">
          <div className="flex flex-wrap items-start justify-between gap-2">
            <div className="min-w-0 space-y-0.5">
              <p className="text-lg">{invitation.phone}</p>
              <p className="text-sm text-muted">{fill(w.until, { date: formatDate(invitation.expires_at, locale) })}</p>
            </div>
            <Badge>{invitation.role_label}</Badge>
          </div>
          <AskFirst
            locale={locale}
            label={w.cancel}
            question={fill(w.cancelQuestion, { phone: invitation.phone })}
            confirmLabel={w.cancelConfirm}
            busyLabel={w.cancelling}
            cancelLabel={w.keep}
            done={w.cancelled}
            t={t}
            call={(client) => client.DELETE("/me/business/team/invitations/{id}", { params: { path: { id: invitation.id } } })}
          />
        </li>
      ))}
    </ul>
  );
}

/** A team member leaves the business's team, after a question. Their ads stay theirs. */
export function LeaveTeam({ locale, business, t }: { locale: Locale; business: string; t: TeamText }) {
  return (
    <AskFirst
      locale={locale}
      label={t.leave}
      question={fill(t.leaveQuestion, { name: business })}
      confirmLabel={t.leaveConfirm}
      busyLabel={t.leaving}
      cancelLabel={t.cancel}
      done={t.left}
      t={t}
      call={(client) => client.DELETE("/me/business/membership")}
    />
  );
}

/**
 * The invitations to a team waiting for the member (K-5-02), on their account page: which business,
 * the role offered and what it may do, the number it was sent to (masked) and until when it waits.
 * Accepting opens the team; a member who already owns a business or works for one leaves it first.
 */
export function InvitationAnswers({ locale, invitations, canAccept, t }: { locale: Locale; invitations: ReceivedInvitation[]; canAccept: boolean; t: InvitationsText }) {
  return (
    <div className="space-y-3">
      {canAccept ? null : (
        <Banner tone="caution">{t.busy}</Banner>
      )}
      <ul className="divide-y divide-line">
        {invitations.map((invitation) => (
          <InvitationRow key={invitation.id} locale={locale} invitation={invitation} canAccept={canAccept} t={t} />
        ))}
      </ul>
    </div>
  );
}

function InvitationRow({ locale, invitation, canAccept, t }: { locale: Locale; invitation: ReceivedInvitation; canAccept: boolean; t: InvitationsText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState<"accept" | "decline" | null>(null);
  const [pending, startTransition] = useTransition();
  const [error, setError] = useState<string | null>(null);

  async function answer(choice: "accept" | "decline") {
    setBusy(choice);
    setError(null);
    try {
      const path = { params: { path: { id: invitation.id } } };
      const { error: body, response } =
        choice === "accept" ? await api.POST("/me/business/invitations/{id}/accept", path) : await api.POST("/me/business/invitations/{id}/decline", path);
      if (response.ok) {
        toast(choice === "accept" ? t.accepted : t.declined, "success");
        startTransition(() => (choice === "accept" ? router.push(localePath(locale, "/account/business/team")) : router.refresh()));
      } else {
        setError(describeFailure(body, t.unknown).message);
      }
    } catch {
      setError(t.network);
    }
    setBusy(null);
  }

  return (
    <li className="space-y-3 py-3">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <p className="min-w-0 break-words text-lg font-semibold">{invitation.business}</p>
        <Badge tone="verified" icon="shield">
          {invitation.role_label}
        </Badge>
      </div>
      <p className="text-sm">{invitation.role_help}</p>
      <p className="text-sm text-muted">
        {fill(t.sentTo, { phone: invitation.phone })} · {fill(t.until, { date: formatDate(invitation.expires_at, locale) })}
      </p>
      {invitation.shop ? (
        <Link href={localePath(locale, `/shop/${invitation.shop}`)} className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline">
          {t.shop}
        </Link>
      ) : null}
      {error ? (
        <Banner tone="danger" role="alert">
          {error}
        </Banner>
      ) : null}
      <div className="flex flex-wrap gap-2">
        <Button busy={busy === "accept"} disabled={!canAccept || busy !== null || pending} onClick={() => void answer("accept")}>
          {busy === "accept" ? t.accepting : t.accept}
        </Button>
        <Button variant="secondary" busy={busy === "decline"} disabled={busy !== null || pending} onClick={() => void answer("decline")}>
          {busy === "decline" ? t.declining : t.decline}
        </Button>
      </div>
    </li>
  );
}

/**
 * A button that asks first: the question, then the step (red) or "cancel". The page is drawn again
 * after (router.refresh), so the list shows what the API now holds.
 */
function AskFirst({
  locale,
  label,
  question,
  confirmLabel,
  busyLabel,
  cancelLabel,
  done,
  t,
  call,
}: {
  locale: Locale;
  label: string;
  question: string;
  confirmLabel: string;
  busyLabel: string;
  cancelLabel: string;
  done: string;
  t: Errors;
  call: Call;
}) {
  const router = useRouter();
  const toast = useToast();
  const [asking, setAsking] = useState(false);
  const [busy, setBusy] = useState(false);
  const [pending, startTransition] = useTransition();
  const [error, setError] = useState<string | null>(null);

  async function run() {
    setBusy(true);
    setError(null);
    try {
      const { error: body, response } = await call(browserApi(locale));
      if (response.ok) {
        setAsking(false);
        toast(done, "success");
        startTransition(() => router.refresh());
      } else {
        setError(describeFailure(body, t.unknown).message);
      }
    } catch {
      setError(t.network);
    }
    setBusy(false);
  }

  if (!asking) {
    return (
      <Button size="sm" variant="secondary" onClick={() => setAsking(true)}>
        {label}
      </Button>
    );
  }

  return (
    <div className="w-full space-y-3 rounded-xl border border-line p-3">
      <p>{question}</p>
      {error ? (
        <Banner tone="danger" role="alert">
          {error}
        </Banner>
      ) : null}
      <div className="flex flex-wrap gap-2">
        <Button variant="danger" busy={busy || pending} onClick={() => void run()}>
          {busy || pending ? busyLabel : confirmLabel}
        </Button>
        <Button variant="ghost" disabled={busy} onClick={() => setAsking(false)}>
          {cancelLabel}
        </Button>
      </div>
    </div>
  );
}
