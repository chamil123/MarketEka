import Link from "next/link";
import { Badge } from "@/components/ui/Badge";
import { Card } from "@/components/ui/Card";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount, formatDate } from "@/i18n/format";
import { adPath } from "@/lib/ads/url";
import type { MyReview, SellerReview, SellerReviewsPage } from "@/lib/api/reviews";
import { shareOf, starsOf } from "@/lib/reviews";
import { RatingLine } from "./RatingLine";
import { ReportReview } from "./ReportReview";

/**
 * A seller's reviews on their profile (K-5-09, TRS-06): the rating, how many reviews gave each
 * number of stars, who may review, then the reviews, the latest first, with the seller's answers
 * and "Report this review". `here`: the profile's address, for the pages (?reviews=).
 */
export function SellerReviews({ page, pageNo, here, locale, t }: { page: SellerReviewsPage; pageNo: number; here: string; locale: Locale; t: Dictionary }) {
  const r = t.reviews;
  const { summary, stars, last_page: last, min_shown: minShown } = page.meta;

  return (
    <section id="reviews" aria-labelledby="reviews-title" className="scroll-mt-20 space-y-4">
      <Card className="space-y-3">
        <h2 id="reviews-title" className="text-lg font-bold">
          {r.title}
        </h2>
        {summary.count === 0 ? <p>{r.none}</p> : <RatingLine rating={summary} t={r} />}
        {summary.count > 0 && summary.average === null ? <p className="text-sm text-muted">{fill(r.few, { min: minShown })}</p> : null}
        {summary.count > 0 ? (
          <ul className="space-y-1.5">
            {stars.map((row) => (
              <li key={row.rating} className="grid grid-cols-[5rem_1fr_3rem] items-center gap-2 text-sm">
                <span aria-hidden="true">{fill(r.starRow, { rating: row.rating })}</span>
                <span aria-hidden="true" className="h-2 overflow-hidden rounded-full bg-surface">
                  <span className="block h-full rounded-full bg-warning" style={{ width: `${shareOf(row.reviews, summary.count)}%` }} />
                </span>
                <span aria-hidden="true" className="text-end tabular-nums text-muted">
                  {formatCount(row.reviews)}
                </span>
                <span className="sr-only">{fill(r.starRowLabel, { rating: row.rating, count: formatCount(row.reviews) })}</span>
              </li>
            ))}
          </ul>
        ) : null}
        <p className="text-sm text-muted">{r.rule}</p>
      </Card>

      {page.data.length > 0 ? (
        <ul className="space-y-3">
          {page.data.map((review) => (
            <li key={review.id}>
              <ReviewCard review={review} locale={locale} t={t} />
            </li>
          ))}
        </ul>
      ) : null}

      {last > 1 ? (
        <nav aria-label={r.title} className="flex flex-wrap justify-between gap-3 text-sm">
          {pageNo > 1 ? (
            <Link href={pageNo === 2 ? `${here}#reviews` : `${here}?reviews=${pageNo - 1}#reviews`} className="inline-flex min-h-11 items-center text-primary underline">
              {r.newer}
            </Link>
          ) : (
            <span />
          )}
          {pageNo < last ? (
            <Link href={`${here}?reviews=${pageNo + 1}#reviews`} className="inline-flex min-h-11 items-center text-primary underline">
              {r.older}
            </Link>
          ) : null}
        </nav>
      ) : null}
    </section>
  );
}

/** One review as written, in its own language, with the seller's answer under it. */
export function ReviewCard({ review, locale, t, report = true }: { review: SellerReview | MyReview; locale: Locale; t: Dictionary; report?: boolean }) {
  const r = t.reviews;

  return (
    <Card className="space-y-2">
      <p className="flex flex-wrap items-baseline gap-x-2">
        <span aria-hidden="true" className="text-lg text-warning">
          {starsOf(review.rating)}
        </span>
        <span className="sr-only">{fill(r.stars, { rating: review.rating })}</span>
        {review.created_at ? <span className="text-sm text-muted">{formatDate(review.created_at, locale)}</span> : null}
      </p>
      {review.tags.length > 0 ? (
        <ul className="flex flex-wrap gap-1.5">
          {review.tags.map((tag) => (
            <li key={tag.key}>
              <Badge>{tag.label}</Badge>
            </li>
          ))}
        </ul>
      ) : null}
      {review.body ? (
        <p lang={review.text_lang ?? undefined} className="whitespace-pre-line [overflow-wrap:anywhere]">
          {review.body}
        </p>
      ) : null}
      <p className="text-sm text-muted">
        {review.reviewer.name ?? r.unnamed}
        {" · "}
        {review.ad ? (
          <Link href={adPath(locale, "", review.ad.id)} className="underline">
            {fill(r.about, { title: review.ad.title })}
          </Link>
        ) : (
          r.adGone
        )}
      </p>
      {review.reply?.body ? (
        <div className="rounded-lg bg-surface p-3 text-sm">
          <p className="font-semibold">{r.reply}</p>
          <p lang={review.reply.text_lang ?? undefined} className="whitespace-pre-line [overflow-wrap:anywhere]">
            {review.reply.body}
          </p>
        </div>
      ) : null}
      {report ? <ReportReview locale={locale} id={review.id} t={{ ...r, network: t.errors.network }} /> : null}
    </Card>
  );
}
