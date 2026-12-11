import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { ShopProfile } from "@/components/shop/ShopProfile";
import { Banner } from "@/components/ui/Banner";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { alternatesFor } from "@/i18n/metadata";
import { truncateText } from "@/i18n/text";
import { isUlid } from "@/lib/api/chat";
import { getSeller, pageOf } from "@/lib/api/sellers";
import { getShop } from "@/lib/api/shops";

/**
 * The shop's name, what it says about itself, canonical and hreflang links. Indexed on the same
 * rule as the seller's profile (the API's `indexable`, first page only); otherwise "noindex, follow".
 */
export async function generateMetadata({ params, searchParams }: PageProps<"/[lang]/shop/[id]">): Promise<Metadata> {
  const { lang, id } = await params;
  if (!isLocale(lang) || !isUlid(id)) return {};
  const page = pageOf((await searchParams).page);
  const [answer, seller] = await Promise.all([getShop(lang, id), getSeller(lang, id, page)]);
  const t = getDictionary(lang);
  if (answer.status !== "ok") return { title: t.shop.error, robots: { index: false, follow: true } };

  const shop = answer.shop;
  const title = fill(t.shop.title, { name: shop.name });
  const description = shop.about ? truncateText(shop.about.replace(/\s+/g, " "), 160) : fill(t.shop.description, { name: shop.name });
  const indexable = seller.status === "ok" && seller.seller.indexable && page === 1;

  return {
    title,
    description,
    alternates: alternatesFor(lang, `/shop/${shop.id}`),
    ...(indexable ? {} : { robots: { index: false, follow: true } }),
    openGraph: { title, description, ...(shop.logo ? { images: [{ url: shop.logo.full, width: 512, height: 512 }] } : {}) },
  };
}

/**
 * A verified business's shop page (K-5-03): /{lang}/shop/{id}, keyed like the seller's profile by
 * the owner's public id, with ?page= for older ads. Streams inside Suspense: the id is known only
 * at request time; the shop and the ads come from short caches, the same for everyone.
 */
export default function ShopPage({ params, searchParams }: PageProps<"/[lang]/shop/[id]">) {
  return (
    <section className="mx-auto max-w-3xl space-y-5">
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <Skeleton className="h-40" />
            <Skeleton className="h-64" />
          </div>
        }
      >
        <ShopBody params={params} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function ShopBody({ params, searchParams }: { params: Promise<{ lang: string; id: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const { lang, id } = await params;
  if (!isLocale(lang) || !isUlid(id)) notFound();
  const t = getDictionary(lang);
  const [answer, seller] = await Promise.all([getShop(lang, id), getSeller(lang, id, pageOf((await searchParams).page))]);

  if (answer.status === "missing") notFound();
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.shop.error}
      </Banner>
    );
  }

  return <ShopProfile shop={answer.shop} seller={seller.status === "ok" ? seller.seller : null} locale={lang} t={t} now={new Date()} />;
}
