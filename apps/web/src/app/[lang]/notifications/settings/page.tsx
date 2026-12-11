import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { MarketingChoices, type MarketingChannel } from "@/components/account/MarketingChoices";
import { NoticeChoices } from "@/components/notifications/NoticeChoices";
import { PushSwitch } from "@/components/push/PushSwitch";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getNotificationSettings } from "@/lib/api/notificationSettings";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/notifications/settings">): Promise<Metadata> {
  return pageMetadata(params, "/notifications/settings", (lang) => getDictionary(lang).notificationSettings.title, { robots: { index: false, follow: false } });
}

/**
 * Notification settings (K-4-14, NTF-06; 09 §5.7 "Settings link at the top"): for each kind of
 * notice, email and push on or off; quiet hours; alerts on this device; and, apart from them,
 * offers and news, off until the member turns them on (marketing consent, BR10). Every notice
 * still reaches the notification centre. The choices read the session, so they stream in Suspense.
 */
export default async function NotificationSettingsPage({ params }: PageProps<"/[lang]/notifications/settings">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/notifications")} className="inline-block text-sm text-primary underline">
        {t.notificationSettings.back}
      </Link>
      <h1 className="text-2xl font-bold">{t.notificationSettings.title}</h1>
      <p className="text-muted">{t.notificationSettings.intro}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-64" />
            <Skeleton className="h-40" />
          </div>
        }
      >
        <Settings locale={lang} t={t} />
      </Suspense>
    </section>
  );
}

async function Settings({ locale, t }: { locale: Locale; t: Dictionary }) {
  const answer = await getNotificationSettings(locale);
  const s = t.notificationSettings;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{s.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/notifications/settings"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {s.unavailable}
      </Banner>
    );
  }

  const errors = { network: t.errors.network, unknown: t.errors.unknown };
  // Offers by email only to a verified address; by push to the devices with alerts on.
  const channels: MarketingChannel[] = answer.settings.email ? ["whatsapp", "sms", "email", "push"] : ["whatsapp", "sms", "push"];

  return (
    <>
      <PushSwitch locale={locale} t={{ ...t.push, unknown: t.errors.unknown }} />

      <Card className="space-y-4">
        <h2 className="text-lg font-semibold">{s.choicesTitle}</h2>
        <NoticeChoices locale={locale} initial={answer.settings} t={{ ...s, ...errors }} />
      </Card>

      <Card className="space-y-4">
        <h2 className="text-lg font-semibold">{s.marketingTitle}</h2>
        <p className="text-sm text-muted">{t.account.privacy.marketingIntro}</p>
        <MarketingChoices locale={locale} initial={answer.marketing} channels={channels} t={{ ...t.account.privacy, ...errors }} />
      </Card>
    </>
  );
}
