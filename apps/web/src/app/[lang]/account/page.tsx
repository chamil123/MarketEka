import type { Metadata } from "next";
import { Suspense } from "react";
import { AccountArea } from "@/components/account/AccountArea";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { getDictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";

export async function generateMetadata({ params }: PageProps<"/[lang]/account">): Promise<Metadata> {
  return pageMetadata(params, "/account", (lang) => getDictionary(lang).account.title, { robots: { index: false, follow: true } });
}

/**
 * The account (09 §5.8). The heading is static; who is signed in streams in, because it depends
 * on the visitor's cookie. More tabs (my ads, saved, settings) come with their features.
 */
export default async function AccountPage({ params }: PageProps<"/[lang]/account">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-2xl space-y-4">
      <h1 className="text-2xl font-bold">{t.account.title}</h1>
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-5 w-1/3" />
            <Skeleton className="h-7 w-1/2" />
            <Skeleton className="h-11 w-32" />
          </Card>
        }
      >
        <AccountArea locale={lang} t={t} />
      </Suspense>
    </section>
  );
}
