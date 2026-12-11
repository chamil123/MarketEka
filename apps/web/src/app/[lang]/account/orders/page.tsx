import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { OrderList } from "@/components/checkout/OrderView";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState, Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getMyOrders } from "@/lib/api/orders";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/orders">): Promise<Metadata> {
  return pageMetadata(params, "/account/orders", (lang) => getDictionary(lang).checkout.orders.title, { robots: { index: false, follow: false } });
}

/**
 * The member's orders (K-6-07): boosts and plans bought or given, the newest first, 20 a page. It
 * reads the session and the address, so it streams inside Suspense.
 */
export default async function OrdersPage({ params, searchParams }: PageProps<"/[lang]/account/orders">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);
  const o = t.checkout.orders;

  return (
    <section className="mx-auto max-w-2xl space-y-5">
      <Link href={localePath(lang, "/account")} className="inline-block text-sm text-primary underline">
        {t.account.title}
      </Link>
      <h1 className="text-2xl font-bold">{o.title}</h1>
      <p className="text-muted">{o.intro}</p>
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-20" />
            <Skeleton className="h-20" />
          </div>
        }
      >
        <Orders locale={lang} t={t} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Orders({ locale, t, searchParams }: { locale: Locale; t: Dictionary; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const query = await searchParams;
  const page = Math.min(1000, Math.max(1, Number(query.page) || 1));
  const answer = await getMyOrders(locale, page);
  const o = t.checkout.orders;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.checkout.order.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/orders"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.account.unavailable}
      </Banner>
    );
  }

  const { orders, lastPage } = answer.value;
  const href = (p: number) => `${localePath(locale, "/account/orders")}${p > 1 ? `?page=${p}` : ""}`;

  return (
    <>
      {orders.length === 0 ? <EmptyState title={o.empty} /> : <OrderList locale={locale} orders={orders} t={{ ...t.checkout, network: t.errors.network, unknown: t.errors.unknown }} />}
      {lastPage > 1 ? (
        <nav className="flex items-center justify-between gap-3 text-sm" aria-label={o.title}>
          {page > 1 ? (
            <Link href={href(page - 1)} className="inline-flex min-h-11 items-center text-primary underline">
              {o.newer}
            </Link>
          ) : (
            <span />
          )}
          <span className="text-muted">{fill(o.page, { page, pages: lastPage })}</span>
          {page < lastPage ? (
            <Link href={href(page + 1)} className="inline-flex min-h-11 items-center text-primary underline">
              {o.older}
            </Link>
          ) : (
            <span />
          )}
        </nav>
      ) : null}
    </>
  );
}
