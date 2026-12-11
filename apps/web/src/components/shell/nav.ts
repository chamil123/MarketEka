import type { IconName } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localeOf, localePath } from "@/i18n/paths";

export type NavKey = "home" | "search" | "post" | "messages" | "account";

export type NavItem = {
  key: NavKey;
  href: string;
  /** Full words, for the top bar on wide screens ("Post an ad"). */
  label: string;
  /** Words that fit the phone's bottom bar ("Post"). */
  short: string;
  icon: IconName;
};

/** The five places of the phone's bottom bar, in order (09 §4): Home · Search · Post · Messages · Account. */
export function navItems(locale: Locale, t: Dictionary["nav"]): NavItem[] {
  return [
    { key: "home", href: localePath(locale), label: t.home, short: t.home, icon: "home" },
    { key: "search", href: localePath(locale, "/ads"), label: t.search, short: t.search, icon: "search" },
    { key: "post", href: localePath(locale, "/post"), label: t.post, short: t.postShort, icon: "plus" },
    { key: "messages", href: localePath(locale, "/messages"), label: t.messages, short: t.messages, icon: "chat" },
    { key: "account", href: localePath(locale, "/account"), label: t.account, short: t.account, icon: "user" },
  ];
}

/**
 * The item of the page being shown, for aria-current: Home only on the home page, the others on
 * their page and the pages below it. Signing in belongs to Account.
 */
export function currentNav(pathname: string, items: NavItem[]): NavKey | null {
  const path = pathname.length > 1 ? pathname.replace(/\/+$/, "") : pathname;

  for (const item of items) {
    if (item.key === "home" ? path === item.href : path === item.href || path.startsWith(`${item.href}/`)) {
      return item.key;
    }
  }

  const locale = localeOf(path);
  return locale && path === localePath(locale, "/sign-in") ? "account" : null;
}
