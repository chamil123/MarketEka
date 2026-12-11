"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useRef } from "react";
import { Icon } from "@/components/ui/Icon";
import { LOCALE_COOKIE, LOCALE_NAMES, LOCALES, type Locale } from "@/i18n/config";
import { localePath, switchLocalePath } from "@/i18n/paths";

type Props = { current: Locale; label: string };

/**
 * Always visible (09 §2). Keeps the visitor on the same page in the other language and
 * remembers the choice for their next visit to a bare URL.
 */
export function LanguageSwitch(props: Props) {
  return <LanguageLinks {...props} pathname={usePathname()} />;
}

const remember = (locale: Locale) => {
  document.cookie = `${LOCALE_COOKIE}=${locale}; path=/; max-age=31536000; samesite=lax`;
};

/**
 * The links themselves. Without a pathname (the Suspense fallback, before the address is known)
 * they lead to each language's home page.
 *
 * Phones (under 40 rem): one button, the current language, that opens the three. Three buttons
 * side by side did not fit a 360 px screen beside the name in Tamil (measured 9 Dec 2026, page
 * 473 px wide; `npm run perf:fit`). From 40 rem: the three side by side.
 */
export function LanguageLinks({ current, label, pathname }: Props & { pathname?: string | null }) {
  const hrefOf = (locale: Locale) => (pathname ? switchLocalePath(pathname, locale) : localePath(locale));

  return (
    <>
      <LanguageMenu key={current} current={current} label={label} hrefOf={hrefOf} />
      <nav aria-label={label} data-topbar-lang className="hidden items-center gap-0.5 rounded-full bg-surface p-0.5 text-sm sm:flex">
        {LOCALES.map((locale) => (
          <Link
            key={locale}
            href={hrefOf(locale)}
            hrefLang={locale}
            lang={locale}
            aria-current={locale === current ? "true" : undefined}
            title={LOCALE_NAMES[locale].name}
            onClick={() => remember(locale)}
            className={
              locale === current
                ? "inline-flex min-h-11 min-w-11 items-center justify-center rounded-full bg-bg px-2 font-bold text-fg shadow-card"
                : "inline-flex min-h-11 min-w-11 items-center justify-center rounded-full px-2 text-muted transition-colors duration-150 hover:text-fg"
            }
          >
            {LOCALE_NAMES[locale].short}
          </Link>
        ))}
      </nav>
    </>
  );
}

/**
 * The languages at the foot of every page (09 §5.1), each in its own name and script, to the same
 * page in that language. In the footer's Suspense, so the prerendered footer keeps its links to
 * each language's home page until the address is known.
 */
export function FooterLanguages(props: Props) {
  return <FooterLanguageLinks {...props} pathname={usePathname()} />;
}

export function FooterLanguageLinks({ current, label, pathname }: Props & { pathname?: string | null }) {
  return (
    <nav aria-label={label}>
      <ul className="flex flex-wrap gap-x-5">
        {LOCALES.map((locale) => (
          <li key={locale}>
            <Link
              href={pathname ? switchLocalePath(pathname, locale) : localePath(locale)}
              hrefLang={locale}
              lang={locale}
              aria-current={locale === current ? "true" : undefined}
              onClick={() => remember(locale)}
              className={`inline-flex min-h-11 items-center text-sm transition-colors duration-150 hover:text-on-ink hover:underline ${locale === current ? "font-bold text-on-ink" : "text-on-ink-muted"}`}
            >
              {LOCALE_NAMES[locale].name}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}

/**
 * The phone's switch: a native disclosure, so it opens before the page's script runs. Its list
 * floats under the bar, each language in its own name. A tap outside it, Escape or a choice
 * closes it; a new language draws it again, closed (its key).
 */
function LanguageMenu({ current, label, hrefOf }: Props & { hrefOf: (locale: Locale) => string }) {
  const menu = useRef<HTMLDetailsElement>(null);

  useEffect(() => {
    const close = (event: PointerEvent | KeyboardEvent) => {
      const details = menu.current;
      if (!details?.open) return;
      if (event instanceof KeyboardEvent) {
        if (event.key !== "Escape") return;
        details.open = false;
        details.querySelector("summary")?.focus();
      } else if (!details.contains(event.target as Node)) {
        details.open = false;
      }
    };
    document.addEventListener("pointerdown", close);
    document.addEventListener("keydown", close);
    return () => {
      document.removeEventListener("pointerdown", close);
      document.removeEventListener("keydown", close);
    };
  }, []);

  return (
    <details ref={menu} data-topbar-lang className="relative sm:hidden">
      <summary
        aria-label={`${label}: ${LOCALE_NAMES[current].name}`}
        className="inline-flex min-h-11 min-w-11 cursor-pointer list-none items-center justify-center gap-1 rounded-full bg-surface px-2.5 text-sm font-bold text-fg [&::-webkit-details-marker]:hidden"
      >
        <Icon name="globe" className="size-4" />
        <span lang={current}>{LOCALE_NAMES[current].short}</span>
      </summary>
      <nav aria-label={label} className="absolute top-full right-0 z-40 mt-1 min-w-40 rounded-2xl border border-line bg-bg p-1 shadow-raised">
        <ul>
          {LOCALES.map((locale) => (
            <li key={locale}>
              <Link
                href={hrefOf(locale)}
                hrefLang={locale}
                lang={locale}
                aria-current={locale === current ? "true" : undefined}
                onClick={() => {
                  remember(locale);
                  if (menu.current) menu.current.open = false;
                }}
                className={`flex min-h-11 items-center justify-between gap-3 rounded-xl px-3 hover:bg-surface ${locale === current ? "font-bold text-fg" : "text-fg"}`}
              >
                {LOCALE_NAMES[locale].name}
                {locale === current ? <Icon name="check" className="size-4 text-primary" /> : null}
              </Link>
            </li>
          ))}
        </ul>
      </nav>
    </details>
  );
}
