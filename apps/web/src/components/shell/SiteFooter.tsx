import Link from "next/link";
import { Suspense } from "react";
import { FooterLanguageLinks, FooterLanguages } from "@/components/LanguageSwitch";
import { DataSaverSwitch } from "@/components/pwa/AppParts";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { BrandMark } from "./BrandMark";

/**
 * The foot of every public page (09 §5.1): the pages people look for at the end of one. Only
 * pages that exist are linked: help and about (K-4-21), the rules, the safety centre (K-4-10) and
 * the legal texts, and the price page (K-2-23). Then the three languages, to the same page in each,
 * and the data saver switch (K-4-23), which the app script works. It reads nothing about the
 * visitor, so the layout can prerender it.
 *
 * Drawn on the deep navy ink (`data-ink` gives its focus ring the ink's text colour), so the page
 * visibly ends here.
 */
export function SiteFooter({ locale, t }: { locale: Locale; t: Dictionary }) {
  const links = [
    { href: "/help", label: t.help.title },
    { href: "/about", label: t.about.title },
    { href: "/rules", label: t.rules.title },
    { href: "/pricing", label: t.pricing.title },
    { href: "/safety", label: t.safety.title },
    { href: "/terms", label: t.legal.terms },
    { href: "/privacy", label: t.legal.privacy },
  ];

  return (
    <footer data-ink="" className="bg-ink pb-24 text-on-ink lg:pb-0">
      <div className="mx-auto grid w-full max-w-6xl gap-6 px-4 pt-10 pb-6 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] md:gap-10 md:pt-12">
        <div className="space-y-3">
          <p className="flex items-center gap-2 text-lg font-extrabold">
            <BrandMark className="size-7" />
            <span>{t.brand}</span>
          </p>
          <p className="max-w-xs text-sm text-on-ink-muted">{t.tagline}</p>
        </div>
        <nav aria-label={t.footer.label}>
          <ul className="grid grid-cols-2 gap-x-6 sm:grid-cols-3">
            {links.map((link) => (
              <li key={link.href}>
                <Link href={localePath(locale, link.href)} className="inline-flex min-h-11 items-center text-sm text-on-ink-muted transition-colors duration-150 hover:text-on-ink hover:underline">
                  {link.label}
                </Link>
              </li>
            ))}
          </ul>
        </nav>
      </div>
      <div className="mx-auto w-full max-w-6xl px-4">
        <div className="flex flex-wrap items-center justify-between gap-x-6 border-t border-on-ink/15 py-2 text-sm">
          <Suspense fallback={<FooterLanguageLinks current={locale} label={t.language} />}>
            <FooterLanguages current={locale} label={t.language} />
          </Suspense>
          <DataSaverSwitch label={t.pwa.saver} on={t.pwa.saverOn} off={t.pwa.saverOff} hint={t.pwa.saverHint} className="text-on-ink-muted hover:text-on-ink" />
        </div>
      </div>
    </footer>
  );
}
