"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import type { ReactNode } from "react";
import { cx } from "@/components/ui/cx";
import { Icon } from "@/components/ui/Icon";
import { fill } from "@/i18n/fill";
import { badgeText, useBadges } from "@/lib/member/badges";
import { currentNav, type NavItem, type NavKey } from "./nav";

/** `unreadLabel`: "{count} unread", said after "Messages" when there are unread messages (K-4-01). */
type Props = { items: NavItem[]; label: string; unreadLabel: string };
type Drawn = Props & { current?: NavKey | null; unread?: number };

/**
 * The phone's bottom bar (09 §4): five places, each an icon with its words, Post in the centre
 * and emphasised. Tablets have it too (their top bar has no room for the places' words in Sinhala
 * and Tamil); hidden from 64 rem, where the top bar carries the same links.
 */
export function BottomNav(props: Props) {
  const badges = useBadges();
  return <BottomNavLinks {...props} current={currentNav(usePathname(), props.items)} unread={badges?.messages ?? 0} />;
}

/** The bar itself; also the Suspense fallback while the page's address is not yet known. */
export function BottomNavLinks({ items, label, unreadLabel, current = null, unread = 0 }: Drawn) {
  return (
    <nav aria-label={label} className="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-bg pb-[env(safe-area-inset-bottom)] shadow-bar lg:hidden">
      <ul className="mx-auto grid max-w-lg grid-cols-5">
        {items.map((item) => {
          const active = item.key === current;
          return (
            <li key={item.key}>
              <Link
                href={item.href}
                aria-current={active ? "page" : undefined}
                className={cx(
                  "relative flex min-h-14 flex-col items-center justify-center gap-0.5 px-1 pt-1.5 pb-1 text-center text-xs",
                  active ? "text-primary" : "text-muted hover:text-fg",
                )}
              >
                {/* The current place: its words in colour and a bar above it (not colour alone). Not in
                    bold: "செய்திகள்" (Messages) in bold is about 78 px, and a 360 px phone gives each place 72. */}
                {active && item.key !== "post" ? <span aria-hidden="true" className="absolute inset-x-5 top-0 h-0.5 rounded-full bg-primary" /> : null}
                {item.key === "post" ? (
                  <span className="-mt-5 flex size-12 items-center justify-center rounded-full bg-primary text-on-primary shadow-raised ring-4 ring-bg">
                    <Icon name={item.icon} className="size-6" />
                  </span>
                ) : (
                  <span className="relative">
                    <Icon name={item.icon} className="size-6" />
                    {item.key === "messages" ? <Count count={unread} className="-top-1 -right-2.5" /> : null}
                  </span>
                )}
                <span>{item.short}</span>
                {item.key === "messages" ? <UnreadWords count={unread} label={unreadLabel} /> : null}
              </Link>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}

/** The same places in the top bar on wide screens, with Post as a button at the end (09 §4). */
export function TopNav(props: Props) {
  const badges = useBadges();
  return <TopNavLinks {...props} current={currentNav(usePathname(), props.items)} unread={badges?.messages ?? 0} />;
}

export function TopNavLinks({ items, label, unreadLabel, current = null, unread = 0 }: Drawn) {
  const links = items.filter((item) => item.key !== "home" && item.key !== "post");
  const post = items.find((item) => item.key === "post");

  return (
    <nav aria-label={label} className="hidden items-center gap-1 lg:flex">
      {links.map((item) => (
        <Link
          key={item.key}
          href={item.href}
          aria-current={item.key === current ? "page" : undefined}
          data-topbar-link
          className={cx(
            "inline-flex min-h-11 items-center gap-1.5 rounded-xl px-2.5 font-medium whitespace-nowrap transition-colors duration-150 xl:px-3",
            item.key === current ? "bg-primary-soft font-semibold text-primary" : "text-fg hover:bg-surface",
          )}
        >
          <span className="relative">
            <Icon name={item.icon} />
            {item.key === "messages" ? <Count count={unread} className="-top-1.5 -right-2" /> : null}
          </span>
          {item.label}
          {item.key === "messages" ? <UnreadWords count={unread} label={unreadLabel} /> : null}
        </Link>
      ))}
      {post ? (
        <Link
          href={post.href}
          aria-current={post.key === current ? "page" : undefined}
          data-topbar-cta
          className="ml-1 inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-primary px-4 font-semibold whitespace-nowrap text-on-primary shadow-card transition-colors duration-150 hover:bg-primary-hover xl:ml-2"
        >
          <Icon name="plus" />
          {post.label}
        </Link>
      ) : null}
    </nav>
  );
}

/** The unread count on the Messages icon, for the eye; UnreadWords says it. */
function Count({ count, className }: { count: number; className: string }): ReactNode {
  if (count <= 0) return null;
  return (
    <span aria-hidden="true" className={cx("absolute min-w-4 rounded-full bg-danger px-1 text-center text-[0.625rem] leading-4 font-bold text-on-primary", className)}>
      {badgeText(count)}
    </span>
  );
}

/** "2 unread", read after "Messages" by screen readers. */
function UnreadWords({ count, label }: { count: number; label: string }): ReactNode {
  return count > 0 ? <span className="sr-only">{`, ${fill(label, { count })}`}</span> : null;
}
