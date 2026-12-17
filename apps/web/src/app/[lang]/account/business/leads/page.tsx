import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { LeadsArea } from "@/components/account/LeadsArea";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { leadFilters } from "@/lib/api/business";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/business/leads">): Promise<Metadata> {
  return pageMetadata(params, "/account/business/leads", (lang) => getDictionary(lang).account.business.leads.title, { robots: { index: false, follow: false } });
}

/**
 * A business's lead inbox (K-5-04, BIZ-05; 09 §5.10): the buyers who chatted, saw the number or
 * opened WhatsApp about the team's ads, one lead per buyer and ad, with the overview, filters,
 * and for each lead its chat, status and who answers it. The owner and managers see every lead;
 * an agent the leads on their own ads and those given to them. The leads are known only from the
 * session, so they stream in Suspense; never indexed.
 */
export default async function LeadsPage({ params, searchParams }: PageProps<"/[lang]/account/business/leads">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const l = t.account.business.leads;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account/business")} className="inline-block text-sm text-primary underline">
        {l.back}
      </Link>
      <h1 className="text-2xl font-bold">{l.title}</h1>
      <p className="text-muted">{l.intro}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-24" />
            <Skeleton className="h-11" />
            <Skeleton className="h-32" />
            <Skeleton className="h-32" />
          </div>
        }
      >
        <Leads locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Leads({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  return <LeadsArea locale={locale} t={t} filters={leadFilters(await searchParams)} />;
}
