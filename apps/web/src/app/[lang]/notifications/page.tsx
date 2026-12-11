import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { MarkNoticesRead } from "@/components/notifications/MarkNoticesRead";
import { PushSwitch } from "@/components/push/PushSwitch";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { cx } from "@/components/ui/cx";
import { EmptyState, Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { formatDate, formatDateTime } from "@/i18n/format";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getNotices, type NoticeGroup } from "@/lib/api/notifications";
import { signInPath } from "@/lib/auth/redirect";
import { byDay } from "@/lib/notifications/days";

export async function generateMetadata({ params }: PageProps<"/[lang]/notifications">): Promise<Metadata> {
  return pageMetadata(params, "/notifications", (lang) => getDictionary(lang).notifications.title, { robots: { index: false, follow: false } });
}

const GROUPS: NoticeGroup[] = ["ads", "messages", "alerts", "account"];

/**
 * The notification centre (K-2-22, 09 §5.7): one list, the newest first, grouped by day, with the
 * filters All · Ads · Messages · Search alerts · Account. Each item says what happened and opens the
 * page to act on it. Opening the centre marks everything read. The list reads the session, so it
 * streams in Suspense. Above it, the switch for alerts on this device (web push, K-4-13), and at
 * the top the link to the notification settings (K-4-14).
 */
export default async function NotificationsPage({ params, searchParams }: PageProps<"/[lang]/notifications">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-bold">{t.notifications.title}</h1>
        <ButtonLink href={localePath(lang, "/notifications/settings")} variant="secondary" size="sm">
          {t.notificationSettings.open}
        </ButtonLink>
      </div>
      <p className="text-muted">{t.notifications.intro}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-10" />
            <Skeleton className="h-20" />
            <Skeleton className="h-20" />
          </div>
        }
      >
        <Notices locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Notices({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const query = await searchParams;
  const group = GROUPS.find((g) => g === query.group) ?? null;
  const page = Math.max(1, Number(query.page) || 1);
  const answer = await getNotices(locale, group, page);
  const n = t.notifications;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{n.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/notifications"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {n.unavailable}
      </Banner>
    );
  }

  const href = (g: NoticeGroup | null, p = 1) =>
    `${localePath(locale, "/notifications")}${g || p > 1 ? `?${new URLSearchParams({ ...(g ? { group: g } : {}), ...(p > 1 ? { page: String(p) } : {}) })}` : ""}`;

  return (
    <>
      <PushSwitch locale={locale} t={{ ...t.push, unknown: t.errors.unknown }} />

      <nav aria-label={n.filters}>
        <ul className="flex gap-2 overflow-x-auto pb-1 text-sm">
          {[null, ...GROUPS].map((g) => (
            <li key={g ?? "all"} className="shrink-0">
              <Link
                href={href(g)}
                aria-current={g === group ? "page" : undefined}
                className={cx("inline-flex min-h-11 items-center rounded-full border px-4", g === group ? "border-primary bg-primary-soft font-semibold text-primary" : "border-line")}
              >
                {g ? n[g] : n.all}
              </Link>
            </li>
          ))}
        </ul>
      </nav>

      {answer.notices.length === 0 ? (
        <EmptyState icon="bell" title={n.empty} />
      ) : (
        byDay(answer.notices).map(({ day, notices }) => (
          <section key={day} className="space-y-2" aria-label={formatDate(notices[0].created_at, locale)}>
            <h2 className="text-sm font-semibold text-muted">{formatDate(notices[0].created_at, locale)}</h2>
            <ul className="space-y-2">
              {notices.map((notice) => (
                <li key={notice.id}>
                  <Link href={localePath(locale, notice.path)} className="block rounded-xl border border-line p-4 hover:bg-surface">
                    <span className="flex items-start justify-between gap-2">
                      <span className={cx("text-base", notice.read ? "font-medium" : "font-bold")}>{notice.title}</span>
                      {notice.read ? null : <Badge tone="verified">{n.unread}</Badge>}
                    </span>
                    <span className="mt-1 block text-sm">{notice.text}</span>
                    <span className="mt-1 block text-xs text-muted">{formatDateTime(notice.created_at, locale)}</span>
                  </Link>
                </li>
              ))}
            </ul>
          </section>
        ))
      )}

      {answer.lastPage > 1 ? (
        <nav className="flex justify-between text-sm" aria-label={n.title}>
          {page > 1 ? <Link href={href(group, page - 1)} className="text-primary underline">{n.newer}</Link> : <span />}
          {page < answer.lastPage ? <Link href={href(group, page + 1)} className="text-primary underline">{n.older}</Link> : null}
        </nav>
      ) : null}

      <MarkNoticesRead locale={locale} any={answer.notices.some((notice) => !notice.read)} />
    </>
  );
}
