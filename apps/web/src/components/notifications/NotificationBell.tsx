"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useMemo } from "react";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { badgeText, refreshBadges, useBadges } from "@/lib/member/badges";
import { bellLabel } from "@/lib/notifications/days";

/**
 * The bell in the top bar (09 §4, K-2-22). The bar is the same for everyone, so the counts are
 * asked for in the browser, after the page is shown, and again on each page; a visitor who is not
 * signed in sees the bell without a count. The same answer gives Messages its count (K-4-01).
 */
export function NotificationBell({ locale, t }: { locale: Locale; t: { label: string; unread: string } }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const pathname = usePathname();
  const badges = useBadges();

  useEffect(() => {
    void refreshBadges(api);
  }, [api, pathname]);

  return <BellLink locale={locale} t={t} count={badges?.notifications ?? null} />;
}

/** The bell itself, with its count when there is one; also the Suspense fallback, without one. */
export function BellLink({ locale, t, count = null }: { locale: Locale; t: { label: string; unread: string }; count?: number | null }) {
  const label = bellLabel(count, t);

  return (
    <Link href={localePath(locale, "/notifications")} aria-label={label} title={label} data-topbar-icon className="relative inline-flex size-11 items-center justify-center rounded-full text-fg hover:bg-surface">
      <Icon name="bell" />
      {count && count > 0 ? (
        <span aria-hidden="true" className="absolute top-1 right-1 min-w-5 rounded-full bg-danger px-1 text-center text-xs font-bold text-on-primary">
          {badgeText(count)}
        </span>
      ) : null}
    </Link>
  );
}
