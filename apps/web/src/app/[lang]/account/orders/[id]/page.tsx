import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { OrderView } from "@/components/checkout/OrderView";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { getMyOrder } from "@/lib/api/orders";
import { signInPath } from "@/lib/auth/redirect";

export const metadata: Metadata = { robots: { index: false, follow: false } };

/**
 * One of the member's orders (K-6-07): where the gateway sends the member back after paying, or
 * after leaving its page (`?cancelled=1`). It reads the session, so it streams inside Suspense.
 */
export default function OrderPage({ params, searchParams }: PageProps<"/[lang]/account/orders/[id]">) {
  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <Skeleton className="h-8 w-1/2" />
            <Skeleton className="h-32" />
          </Card>
        }
      >
        <Order params={params} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Order({ params, searchParams }: { params: Promise<{ lang: string; id: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const [{ lang, id }, query] = await Promise.all([params, searchParams]);
  if (!isLocale(lang)) notFound();
  const t = getDictionary(lang);
  const c = t.checkout;
  const answer = await getMyOrder(lang, id);

  if (answer.status === "missing") notFound();
  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{c.order.guest}</p>
        <ButtonLink href={signInPath(lang, localePath(lang, `/account/orders/${id}`))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }

  return (
    <>
      <Link href={localePath(lang, "/account/orders")} className="inline-block text-sm text-primary underline">
        {c.orders.title}
      </Link>
      <h1 className="text-2xl font-bold">{c.order.title}</h1>
      {answer.status === "ok" ? (
        <OrderView locale={lang} order={answer.value} left={query.cancelled === "1"} t={{ ...c, network: t.errors.network, unknown: t.errors.unknown }} />
      ) : (
        <Banner tone="caution" role="alert">
          {c.order.unavailable}
        </Banner>
      )}
    </>
  );
}
