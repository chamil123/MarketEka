import Link from "next/link";
import type { ReactNode } from "react";
import { cx } from "@/components/ui/cx";
import { Icon, type IconName } from "@/components/ui/Icon";

/**
 * A row of filter chips for a list in the member's account (the lead inbox, K-5-04; the team's
 * ads, K-5-05): links that keep the other filters, the chosen one marked, scrolling sideways on a
 * narrow screen.
 */
export function FilterRow({ label, children }: { label: string; children: ReactNode }) {
  return (
    <nav aria-label={label}>
      <ul className="flex gap-2 overflow-x-auto pb-1 text-sm">{children}</ul>
    </nav>
  );
}

export function FilterLink({ href, current, icon, children }: { href: string; current: boolean; icon?: IconName; children: ReactNode }) {
  return (
    <li className="shrink-0">
      <Link
        href={href}
        aria-current={current ? "page" : undefined}
        className={cx("inline-flex min-h-11 items-center gap-1.5 rounded-full border px-4", current ? "border-2 border-primary bg-primary-soft font-semibold text-primary" : "border-line")}
      >
        {icon ? <Icon name={icon} className="size-4" /> : null}
        {children}
      </Link>
    </li>
  );
}
