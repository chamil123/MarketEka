import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";
import { SellerProfile } from "@/components/seller/SellerProfile";
import { Banner } from "@/components/ui/Banner";
import { Skeleton } from "@/components/ui/Feedback";
import { isLocale } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { alternatesFor } from "@/i18n/metadata";
import { isUlid } from "@/lib/api/chat";
import { getSiteMeta } from "@/lib/api/meta";
import { getSellerReviews } from "@/lib/api/reviews";
import { getSeller, pageOf } from "@/lib/api/sellers";

/**
 * The seller's name, canonical and hreflang links. Search engines index the first page of a seller
 * with enough live ads (the API's `indexable`, as for place and category pages, 12 §3.3); the
 * other pages and thinner profiles are "noindex, follow", so their ads are still found.
 */
export async function generateMetadata({ params, searchParams }: PageProps<"/[lang]/seller/[id]">): Promise<Metadata> {
  const { lang, id } = await params;
  if (!isLocale(lang) || !isUlid(id)) return {};
  const page = pageOf((await searchParams).page);
  const answer = await getSeller(lang, id, page);
  const t = getDictionary(lang);
  if (answer.status !== "ok") return { title: t.seller.error, robots: { index: false, follow: true } };

  const seller = answer.seller;
  const name = seller.name ?? t.ad.unnamed;
  const title = fill(t.seller.title, { name });
  const description = fill(t.seller.description, { name, date: seller.member_since ? formatDate(seller.member_since, lang) : "" });

  return {
    title,
    description,
    alternates: alternatesFor(lang, `/seller/${seller.id}`),
    ...(seller.indexable && page === 1 ? {} : { robots: { index: false, follow: true } }),
    openGraph: { title, description },
  };
}

/**
 * A seller's profile (K-2-13): /{lang}/seller/{id}, with ?page= for their older ads. The id is
 * known only at request time, so the page streams inside Suspense; the profile comes from a short
 * cache, the same for everyone.
 */
export default function SellerPage({ params, searchParams }: PageProps<"/[lang]/seller/[id]">) {
  return (
    <section className="mx-auto max-w-3xl space-y-5">
      <Suspense
        fallback={
          <div className="space-y-3" aria-busy="true">
            <Skeleton className="h-32" />
            <Skeleton className="h-64" />
          </div>
        }
      >
        <Profile params={params} searchParams={searchParams} />
      </Suspense>
    </section>
  );
}

async function Profile({ params, searchParams }: { params: Promise<{ lang: string; id: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const { lang, id } = await params;
  if (!isLocale(lang) || !isUlid(id)) notFound();
  const t = getDictionary(lang);
  const query = await searchParams;
  const reviewsPage = pageOf(query.reviews);
  const [answer, meta] = await Promise.all([getSeller(lang, id, pageOf(query.page)), getSiteMeta(lang)]);
  // The seller's reviews (K-5-09), while they are on.
  const reviews = meta.features.reviews === true ? await getSellerReviews(lang, id, reviewsPage) : null;

  if (answer.status === "missing") notFound();
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {t.seller.error}
      </Banner>
    );
  }

  // A verified business's shop page (K-5-03) is open while business accounts are.
  return (
    <SellerProfile
      seller={answer.seller}
      locale={lang}
      t={t}
      now={new Date()}
      shops={meta.features.business_accounts === true}
      reviews={reviews?.status === "ok" ? { page: reviews.page, pageNo: reviewsPage } : undefined}
    />
  );
}
