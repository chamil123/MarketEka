import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { InvoiceView } from "@/components/checkout/InvoiceView";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { getMyInvoice } from "@/lib/api/orders";
import { signInPath } from "@/lib/auth/redirect";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * An invoice or credit note of the member's (K-6-05), to read, print or save as a PDF from the
 * browser. It reads the session, so it streams inside Suspense.
 */
export default function InvoicePage({ params }: PageProps<"/[lang]/account/invoices/[number]">) {
  return (
    <section className="mx-auto max-w-3xl space-y-5">
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <Skeleton className="h-8 w-1/2" />
            <Skeleton className="h-40" />
          </Card>
        }
      >
        <Invoice params={params} />
      </Suspense>
    </section>
  );
}

async function Invoice({ params }: { params: Promise<{ lang: string; number: string }> }) {
  const { lang, number } = await params;
  if (!isLocale(lang)) notFound();
  const t = getDictionary(lang);
  const answer = await getMyInvoice(lang, number);

  if (answer.status === "missing") notFound();
  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.checkout.order.guest}</p>
        <ButtonLink href={signInPath(lang, localePath(lang, `/account/invoices/${number}`))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.checkout.invoice.unavailable}
      </Banner>
    );
  }

  return <InvoiceView locale={lang} invoice={answer.value} t={t.checkout} />;
}
