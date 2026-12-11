import type { Metadata } from "next";
import { notFound } from "next/navigation";
import type { ReactNode } from "react";
import { SheetDemo, ToastDemo } from "@/components/gallery/Demos";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Chip } from "@/components/ui/Chip";
import { EmptyState, Skeleton } from "@/components/ui/Feedback";
import { CheckboxField, SelectField, TextAreaField, TextField } from "@/components/ui/Field";
import { CategoryIcon } from "@/components/ui/CategoryIcon";
import { Icon, ICON_NAMES } from "@/components/ui/Icon";
import { PAGE_ICON_NAMES, PageIcon } from "@/components/ui/PageIcon";
import { Stepper } from "@/components/ui/Stepper";
import { LOCALE_NAMES, LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { pageLocale } from "@/i18n/page";
import { getCategoryIcons } from "@/lib/api/categoryIcons";

/**
 * The component gallery (K-1-09): every design-system component in this language, light or dark
 * as the device is set. A developer tool, not a public page: it exists under `next dev`, or in a
 * build made with DESIGN_GALLERY=on, and is never indexed. Section headings are the components'
 * code names; everything inside them is real interface text from the dictionaries.
 */
export const metadata: Metadata = { title: "Design system", robots: { index: false, follow: false } };

const SWATCHES = [
  "bg", "surface", "fg", "muted", "line", "primary", "primary-soft", "success", "success-soft",
  "warning", "warning-soft", "danger", "danger-soft", "paid",
];

export default async function DesignGallery({ params }: PageProps<"/[lang]/design">) {
  if (process.env.NODE_ENV !== "development" && process.env.DESIGN_GALLERY !== "on") notFound();
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const icons = await getCategoryIcons();

  return (
    <div className="space-y-10">
      <h1 className="text-2xl font-bold" lang="en">
        Design system
      </h1>

      <Section name="Colours">
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4 md:grid-cols-7">
          {SWATCHES.map((name) => (
            <div key={name} className="space-y-1">
              <div className="h-12 rounded-xl border border-line" style={{ background: `var(--${name})` }} />
              <code className="text-xs text-muted">{name}</code>
            </div>
          ))}
        </div>
      </Section>

      <Section name="Button">
        <div className="flex flex-wrap items-center gap-3">
          <Button>{t.signIn.send}</Button>
          <Button variant="secondary">{t.signIn.resend}</Button>
          <Button variant="ghost">{t.signIn.changeNumber}</Button>
          <Button variant="danger">{t.account.signOut}</Button>
          <Button busy>{t.signIn.sending}</Button>
          <Button size="lg">
            <Icon name="plus" />
            {t.nav.post}
          </Button>
          <Button size="sm" variant="secondary">
            {t.common.close}
          </Button>
        </div>
      </Section>

      <Section name="TextField · SelectField · TextAreaField · CheckboxField">
        <div className="grid gap-5 md:grid-cols-2">
          <TextField id="demo-phone" label={t.signIn.phoneLabel} hint={t.signIn.phoneHint} type="tel" inputMode="tel" />
          <TextField id="demo-phone-error" label={t.signIn.phoneLabel} error={t.signIn.phoneInvalid} defaultValue="011 234 5678" />
          <SelectField id="demo-language" label={t.language} defaultValue={lang}>
            {LOCALES.map((locale) => (
              <option key={locale} value={locale}>
                {LOCALE_NAMES[locale].name}
              </option>
            ))}
          </SelectField>
          <TextAreaField id="demo-text" label={t.soon.title} hint={t.soon.post} />
          <div>
            <CheckboxField id="demo-age" label={t.accept.age} />
            <CheckboxField id="demo-marketing" label={t.account.privacy.whatsapp} hint={t.account.privacy.marketingIntro} />
          </div>
        </div>
      </Section>

      <Section name="Badge">
        <div className="flex flex-wrap gap-2">
          <Badge tone="verified">{t.labels.phoneVerified}</Badge>
          <Badge tone="paid">{t.labels.topAd}</Badge>
          <Badge tone="paid" icon="clock">
            {t.labels.urgent}
          </Badge>
          <Badge tone="caution">{t.labels.returned}</Badge>
          <Badge tone="danger">{t.labels.removed}</Badge>
          <Badge>{t.labels.pending}</Badge>
        </div>
      </Section>

      <Section name="Banner">
        <div className="space-y-3">
          <Banner>{t.home.building}</Banner>
          <Banner tone="success">{t.signIn.codeResent}</Banner>
          <Banner tone="caution">{t.signIn.neverShare}</Banner>
          <Banner tone="danger" title={t.errors.unknown}>
            {t.errors.network}
          </Banner>
        </div>
      </Section>

      <Section name="Stepper · Chip">
        <div className="space-y-5">
          <Stepper
            label={t.signIn.steps.label}
            steps={[t.signIn.steps.phone, t.signIn.steps.code]}
            current={2}
            stepOf={fill(t.common.stepOf, { n: 2, total: 2 })}
          />
          <div className="flex flex-wrap gap-2">
            {LOCALES.map((locale) => (
              <Chip key={locale} selected={locale === lang} lang={locale}>
                {LOCALE_NAMES[locale].name}
              </Chip>
            ))}
          </div>
        </div>
      </Section>

      <Section name="Card · Skeleton · EmptyState">
        <div className="grid gap-4 md:grid-cols-3">
          <Card className="space-y-2">
            <p className="font-semibold">{t.account.title}</p>
            <p className="text-muted">{t.account.guest}</p>
          </Card>
          <Card className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-28" />
            <Skeleton className="h-5 w-2/3" />
            <Skeleton className="h-5 w-1/3" />
          </Card>
          <EmptyState icon="chat" title={t.soon.title}>
            {t.soon.messages}
          </EmptyState>
        </div>
      </Section>

      <Section name="Sheet · Toast">
        <div className="flex flex-wrap gap-3">
          <SheetDemo title={t.language} closeLabel={t.common.close} />
          <ToastDemo label={t.signIn.resend} message={t.signIn.codeResent} />
        </div>
      </Section>

      <Section name="Icon">
        <ul className="grid grid-cols-3 gap-3 sm:grid-cols-6">
          {ICON_NAMES.map((name) => (
            <li key={name} className="flex flex-col items-center gap-1 rounded-xl border border-line p-3">
              <Icon name={name} className="size-6" />
              <code className="text-xs text-muted">{name}</code>
            </li>
          ))}
        </ul>
      </Section>

      <Section name="PageIcon (server-drawn parts only)">
        <ul className="grid grid-cols-3 gap-3 sm:grid-cols-6">
          {PAGE_ICON_NAMES.map((name) => (
            <li key={name} className="flex flex-col items-center gap-1 rounded-xl border border-line p-3">
              <PageIcon name={name} className="size-6" />
              <code className="text-xs text-muted">{name}</code>
            </li>
          ))}
        </ul>
      </Section>

      <Section name="CategoryIcon (the icon set from the API; staff choose one per category)">
        <ul className="grid grid-cols-3 gap-3 sm:grid-cols-6">
          {Object.values(icons).map((drawing) => (
            <li key={drawing.key} className="flex flex-col items-center gap-1 rounded-xl border border-line p-3">
              <span className="flex size-16 items-center justify-center rounded-2xl bg-surface">
                <CategoryIcon drawing={drawing} className="size-11" />
              </span>
              <code className="text-xs text-muted">{drawing.key}</code>
            </li>
          ))}
        </ul>
      </Section>
    </div>
  );
}

function Section({ name, children }: { name: string; children: ReactNode }) {
  return (
    <section className="space-y-3">
      <h2 className="text-lg font-semibold text-muted" lang="en">
        {name}
      </h2>
      {children}
    </section>
  );
}
