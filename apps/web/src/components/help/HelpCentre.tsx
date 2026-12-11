import Link from "next/link";
import { LegalText } from "@/components/legal/LegalText";
import { Card } from "@/components/ui/Card";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import type { PageSummary, SitePage } from "@/lib/api/pages";

/** The pages every help and about page points to: the safety centre, the rules, the legal texts. */
export function moreLinks(t: Dictionary): { href: string; label: string }[] {
  return [
    { href: "/safety", label: t.safety.title },
    { href: "/rules", label: t.rules.title },
    { href: "/terms", label: t.legal.terms },
    { href: "/privacy", label: t.legal.privacy },
  ];
}

/**
 * The help centre (K-4-21, ADM-05; 09 §3 `/{lang}/help`, "Help and contact"): the help pages staff
 * keep, the safety centre, the rules and the legal texts, and how to reach Marketeka: the report
 * buttons first, then the contact address when the owner has set one.
 */
export function HelpCentre({ pages, contactEmail, locale, t }: { pages: PageSummary[]; contactEmail: string | null; locale: Locale; t: Dictionary }) {
  const h = t.help;

  return (
    <div className="space-y-6">
      <header className="space-y-1">
        <h1 className="text-2xl font-bold">{h.title}</h1>
        <p className="text-muted">{h.intro}</p>
      </header>

      <section className="space-y-3" aria-labelledby="help-topics">
        <h2 id="help-topics" className="text-lg font-semibold">
          {h.topics}
        </h2>
        <ul className="space-y-2">
          {pages.map((page) => (
            <li key={page.key}>
              <Link href={localePath(locale, `/help/${page.key}`)} className="block rounded-xl border border-line p-3 transition-colors duration-150 hover:border-muted">
                <span className="flex items-center justify-between gap-2 font-semibold text-primary">
                  {page.title}
                  <Icon name="chevronRight" className="size-4 shrink-0" />
                </span>
                <span className="mt-1 block text-sm text-muted">{page.summary}</span>
              </Link>
            </li>
          ))}
        </ul>
      </section>

      <MoreLinks locale={locale} t={t} heading={h.more} />

      <Card className="space-y-2">
        <h2 className="font-semibold">{h.contactTitle}</h2>
        <p>{fill(h.contactReport, { ad: t.ad.report, member: t.seller.report, chat: t.chat.report })}</p>
        {contactEmail ? <ContactEmail template={h.contactEmail} email={contactEmail} /> : null}
        <p className="font-semibold">{t.chat.reportDanger}</p>
      </Card>
    </div>
  );
}

/** One help page, or the about page: its title, its body as plain text in blocks, then where to go next. */
export function HelpPageView({ page, locale, t }: { page: SitePage; locale: Locale; t: Dictionary }) {
  const isHelp = page.group === "help";

  return (
    <article className="space-y-5">
      {isHelp ? (
        <Link href={localePath(locale, "/help")} className="inline-flex min-h-11 items-center gap-1 text-sm text-primary underline">
          <Icon name="chevronLeft" className="size-4" />
          {t.help.backToHelp}
        </Link>
      ) : null}
      <h1 className="text-3xl font-bold">{page.title}</h1>
      <LegalText body={page.body} />
      <MoreLinks locale={locale} t={t} heading={isHelp ? t.help.more : t.about.more} withHelp={!isHelp} />
    </article>
  );
}

/** "For anything else, write to {email}." with the address as a mail link, in any language's word order. */
function ContactEmail({ template, email }: { template: string; email: string }) {
  const [before, after = ""] = template.split("{email}");

  return (
    <p>
      {before}
      <a href={`mailto:${email}`} className="font-semibold text-primary underline">
        {email}
      </a>
      {after}
    </p>
  );
}

function MoreLinks({ locale, t, heading, withHelp = false }: { locale: Locale; t: Dictionary; heading: string; withHelp?: boolean }) {
  const links = [...(withHelp ? [{ href: "/help", label: t.help.title }] : []), ...moreLinks(t)];

  return (
    <nav aria-label={heading} className="space-y-2">
      <h2 className="text-lg font-semibold">{heading}</h2>
      <ul className="flex flex-wrap gap-x-6 gap-y-1">
        {links.map((link) => (
          <li key={link.href}>
            <Link href={localePath(locale, link.href)} className="inline-flex min-h-11 items-center text-primary underline">
              {link.label}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}
