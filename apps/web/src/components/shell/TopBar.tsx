import Link from "next/link";
import { Suspense } from "react";
import { LanguageLinks, LanguageSwitch } from "@/components/LanguageSwitch";
import { BellLink, NotificationBell } from "@/components/notifications/NotificationBell";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { BrandMark } from "./BrandMark";
import { TopNav, TopNavLinks } from "./Navigation";
import type { NavItem } from "./nav";

/**
 * The top bar (09 §4). Phones and tablets: the name, the language switch and the notifications
 * bell; the places are in the bottom bar. From tablets up the bar sticks to the top (on a phone it
 * scrolls away). Wide screens (64 rem): the places and the Post button too. It never depends on who is signed in, so it is
 * part of the static shell of every page. On the home page it takes the colour of the band under it
 * until the page scrolls (globals.css, data-topbar).
 *
 * The links that mark the current page read the address, which is not known while a page with an
 * unknown parameter is prerendered: they sit in Suspense, with the same links unmarked as fallback.
 */
export function TopBar({ locale, t, items }: { locale: Locale; t: Dictionary; items: NavItem[] }) {
  const bell = { label: t.notifications.bell, unread: t.notifications.bellUnread };

  return (
    <header data-topbar className="border-b border-line bg-bg transition-colors duration-200 md:sticky md:top-0 md:z-30 md:bg-bg/90 md:backdrop-blur-md">
      {/* On a 360 px phone the name in Tamil is as wide as the rest of the bar: the bar's sides
          are narrower there, the name a size smaller, and it may lose its end ("…") rather than
          widen the page. The page must never scroll sideways (`npm run perf:fit`). */}
      <div className="mx-auto flex min-h-14 w-full max-w-6xl items-center justify-between gap-2 px-3 sm:gap-3 sm:px-4 md:min-h-16">
        <Link href={localePath(locale)} data-topbar-brand className="flex min-h-11 min-w-0 items-center gap-2 rounded-xl text-lg font-extrabold text-fg sm:text-xl">
          <BrandMark />
          <span className="min-w-0 truncate font-heading">{t.brand}</span>
        </Link>
        <div className="flex shrink-0 items-center gap-1 sm:gap-1.5 xl:gap-2">
          <Suspense fallback={<TopNavLinks items={items} label={t.nav.label} unreadLabel={t.nav.unread} />}>
            <TopNav items={items} label={t.nav.label} unreadLabel={t.nav.unread} />
          </Suspense>
          <span aria-hidden="true" data-topbar-rule className="mx-1 hidden h-6 w-px bg-line xl:block" />
          <Suspense fallback={<LanguageLinks current={locale} label={t.language} />}>
            <LanguageSwitch current={locale} label={t.language} />
          </Suspense>
          {/* The count is asked for in the browser: the bar stays the same for everyone (K-2-22). */}
          <Suspense fallback={<BellLink locale={locale} t={bell} />}>
            <NotificationBell locale={locale} t={bell} />
          </Suspense>
        </div>
      </div>
    </header>
  );
}
