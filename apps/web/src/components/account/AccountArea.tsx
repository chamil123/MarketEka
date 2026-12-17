import Link from "next/link";
import type { ReactNode } from "react";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate, formatRelative } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { getInvitations } from "@/lib/api/business";
import { getAccount } from "@/lib/api/me";
import { getSiteMeta } from "@/lib/api/meta";
import { getDistricts } from "@/lib/api/places";
import { signInPath } from "@/lib/auth/redirect";
import { EndDeviceButton, EndOthersButton } from "./DeviceActions";
import { EmailForm } from "./EmailForm";
import { ProfileForm } from "./ProfileForm";
import { PhoneList, RemoveEmail } from "./SignInMethods";
import { SignOutButton } from "./SignOutButton";
import { InvitationAnswers } from "./Team";

/**
 * The account (09 §5.8; K-1-13, K-1-14): who is signed in, their profile, their numbers and email
 * address (K-1-12; adding and removing them), their devices, the way to their notification and
 * marketing choices (K-4-14) and the documents they accepted; invitations to a business's team
 * waiting for an answer come first (K-5-02). It reads the session cookie, so the account page
 * renders it inside Suspense; the rest of the page stays static. Facts only (09 §1).
 */
export async function AccountArea({ locale, t }: { locale: Locale; t: Dictionary }) {
  // Invitations are null for a guest and while business accounts are closed.
  const [account, districts, meta, invitations] = await Promise.all([getAccount(locale), getDistricts(locale), getSiteMeta(locale), getInvitations(locale)]);

  if (account.status === "unavailable") {
    return (
      <Banner tone="caution" role="alert">
        {t.account.unavailable}
      </Banner>
    );
  }

  if (account.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.account.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
        {/* A guest's recently viewed ads are on their device (K-4-15). */}
        <ButtonLink href={localePath(locale, "/recent")} variant="secondary" block>
          {t.recent.title}
        </ButtonLink>
      </Card>
    );
  }

  const { user, devices, consents, phones } = account;
  const errors = { network: t.errors.network, unknown: t.errors.unknown };
  const verify = { ...t.account.data.verify, neverShare: t.signIn.neverShare, ...errors };
  const deviceText = { ...t.account.devices, ...errors };
  const others = devices.filter((device) => !device.current);

  return (
    <div className="space-y-6">
      {consents.pending.length > 0 ? (
        <Banner tone="caution" title={t.accept.title} action={<ButtonLink href={localePath(locale, "/account/terms")}>{t.accept.read}</ButtonLink>}>
          {t.accept.intro}
        </Banner>
      ) : null}

      {/* Invitations to a business's team (K-5-02): first, as they wait for an answer. */}
      {meta.features.business_accounts && invitations && invitations.invitations.length > 0 ? (
        <section id="invitations" className="scroll-mt-20">
          <Section title={t.account.business.invitations.title} intro={t.account.business.invitations.intro}>
            <InvitationAnswers
              locale={locale}
              invitations={invitations.invitations}
              canAccept={invitations.can_accept}
              t={{ ...t.account.business.invitations, ...errors }}
            />
          </Section>
        </section>
      ) : null}

      <Card className="space-y-4">
        {user.display_name ? <p className="text-xl font-semibold">{user.display_name}</p> : null}
        <dl className="grid gap-4 sm:grid-cols-2">
          <Fact label={t.account.phone}>
            <span className="flex flex-wrap items-center gap-2">
              <span className="text-lg">{user.phone ?? t.account.none}</span>
              {user.phone ? <Badge tone="verified">{t.labels.phoneVerified}</Badge> : null}
            </span>
          </Fact>
          <Fact label={t.account.email}>
            <span className="break-all">{user.email ?? t.account.none}</span>
          </Fact>
          {user.member_since ? <Fact label={t.account.memberSince}>{formatDate(user.member_since, locale)}</Fact> : null}
          <Fact label={t.account.kind}>{t.account.kinds[user.kind]}</Fact>
        </dl>
        <div className="flex flex-wrap gap-2">
          <ButtonLink href={localePath(locale, "/account/ads")} variant="secondary">
            {t.account.myAds.open}
          </ButtonLink>
          <ButtonLink href={localePath(locale, "/favourites")} variant="secondary">
            {t.favourites.title}
          </ButtonLink>
          <ButtonLink href={localePath(locale, "/search/saved")} variant="secondary">
            {t.savedSearches.title}
          </ButtonLink>
          <ButtonLink href={localePath(locale, "/recent")} variant="secondary">
            {t.recent.title}
          </ButtonLink>
          {/* Reviews written and received (K-5-09), while reviews are on. */}
          {meta.features.reviews ? (
            <ButtonLink href={localePath(locale, "/account/reviews")} variant="secondary">
              {t.reviews.mine.link}
            </ButtonLink>
          ) : null}
          {/* Orders (K-6-07): boosts bought, and plans, while either is offered. */}
          {meta.features.member_checkout || meta.features.business_accounts ? (
            <ButtonLink href={localePath(locale, "/account/orders")} variant="secondary">
              {t.checkout.orders.link}
            </ButtonLink>
          ) : null}
        </div>
      </Card>

      <Section title={t.account.profile.title}>
        <ProfileForm locale={locale} user={user} districts={districts} t={{ ...t.account.profile, ...errors }} />
      </Section>

      <Section title={t.account.phones.title} intro={t.account.phones.intro}>
        <PhoneList
          locale={locale}
          phones={phones}
          t={{
            ...t.account.phones,
            ...errors,
            verify,
            add: { ...t.post.place, neverShare: t.signIn.neverShare, phoneInvalid: t.signIn.phoneInvalid, ...errors, verify },
          }}
        />
      </Section>

      <Section title={t.account.emailSection.title} intro={t.account.emailSection.intro}>
        <div className="flex flex-wrap items-start gap-2">
          <EmailForm
            locale={locale}
            current={user.email}
            t={{
              ...t.account.emailSection,
              invalid: t.signIn.emailInvalid,
              neverShare: t.signIn.neverShareEmail,
              ...errors,
              verify,
            }}
          />
          {user.email ? <RemoveEmail locale={locale} email={user.email} t={{ ...t.account.emailSection, ...errors, verify }} /> : null}
        </div>
      </Section>

      <Section title={t.account.devices.title} intro={t.account.devices.intro}>
        <ul className="divide-y divide-line">
          {devices.map((device) => (
            <li key={device.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
              <div className="flex min-w-0 items-start gap-3">
                <span className="mt-0.5 text-muted">
                  <Icon name={device.kind === "app" ? "phone" : "globe"} />
                </span>
                <div className="min-w-0">
                  <p className="flex flex-wrap items-center gap-2 font-semibold">
                    <span lang="en">{device.device ?? t.account.devices.unknown}</span>
                    {device.current ? <Badge tone="verified">{t.account.devices.thisDevice}</Badge> : null}
                  </p>
                  <p className="text-sm text-muted">
                    {fill(t.account.devices.lastActive, { time: formatRelative(device.last_active_at, locale) })} ·{" "}
                    {fill(t.account.devices.signedIn, { date: formatDate(device.signed_in_at, locale) })}
                  </p>
                </div>
              </div>
              {device.current ? null : <EndDeviceButton locale={locale} id={device.id} t={deviceText} />}
            </li>
          ))}
        </ul>
        {others.length > 1 ? <EndOthersButton locale={locale} t={deviceText} /> : null}
      </Section>

      {/* The optional identity check (K-5-10), while it is offered. */}
      {meta.features.identity_verification ? (
        <Section title={t.account.identity.title} intro={t.account.identity.linkIntro}>
          <ButtonLink href={localePath(locale, "/account/identity")} variant="secondary">
            {t.account.identity.link}
          </ButtonLink>
        </Section>
      ) : null}

      {/* Business accounts (K-5-01), while they are offered. */}
      {meta.features.business_accounts ? (
        <Section title={t.account.business.title} intro={t.account.business.linkIntro}>
          <ButtonLink href={localePath(locale, "/account/business")} variant="secondary">
            {t.account.business.link}
          </ButtonLink>
        </Section>
      ) : null}

      <Section title={t.account.privacy.title} intro={t.account.privacy.settingsIntro}>
        <ButtonLink href={localePath(locale, "/notifications/settings")} variant="secondary">
          {t.account.privacy.settings}
        </ButtonLink>
        <div className="space-y-2 border-t border-line pt-4">
          <Link href={localePath(locale, "/account/blocked")} className="text-primary underline">
            {t.account.blocked.link}
          </Link>
        </div>
        <div className="space-y-2 border-t border-line pt-4">
          <p className="text-sm text-muted">{t.account.data.linkIntro}</p>
          <Link href={localePath(locale, "/account/data")} className="text-primary underline">
            {t.account.data.link}
          </Link>
        </div>
        {consents.documents.length > 0 ? (
          <div className="space-y-2 border-t border-line pt-4">
            <h3 className="font-semibold">{t.account.privacy.documentsTitle}</h3>
            <ul className="space-y-2">
              {consents.documents.map((document) => (
                <li key={document.kind} className="flex flex-wrap items-baseline justify-between gap-2">
                  <span>
                    <span className="font-medium">{document.title}</span>{" "}
                    <span className="text-sm text-muted">
                      {document.accepted_version && document.accepted_at
                        ? fill(t.account.privacy.accepted, { version: document.accepted_version, date: formatDate(document.accepted_at, locale) })
                        : t.account.privacy.notAccepted}
                    </span>
                  </span>
                  <Link href={localePath(locale, `/${document.kind}`)} className="text-primary underline">
                    {t.account.privacy.read}
                  </Link>
                </li>
              ))}
            </ul>
          </div>
        ) : null}
      </Section>

      <SignOutButton locale={locale} label={t.account.signOut} busyLabel={t.account.signingOut} network={t.errors.network} unknown={t.errors.unknown} />
    </div>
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
    <div className="space-y-1">
      <dt className="text-sm text-muted">{label}</dt>
      <dd className="text-lg">{children}</dd>
    </div>
  );
}
