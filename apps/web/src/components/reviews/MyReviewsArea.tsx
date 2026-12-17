import Link from "next/link";
import { Badge } from "@/components/ui/Badge";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import type { MyReviews, ReceivedReviews } from "@/lib/api/reviews";
import { reviewStatus } from "@/lib/reviews";
import { AnswerReview, DeleteReview } from "./ReviewActions";
import { ReviewCard } from "./SellerReviews";

/**
 * A member's reviews (K-5-09; 09 §5.8 "Reviews I wrote"): the sellers they may still review, the
 * reviews they wrote (where each stands; delete), and the reviews of their own ads with their answer.
 * `pageNo`: the page of the reviews of their ads (?page=).
 */
export function MyReviewsArea({ mine, received, pageNo, locale, t }: { mine: MyReviews; received: ReceivedReviews; pageNo: number; locale: Locale; t: Dictionary }) {
  const m = t.reviews.mine;
  const text = { ...m, network: t.errors.network, unknown: t.errors.unknown };
  const here = localePath(locale, "/account/reviews");

  return (
    <div className="space-y-6">
      <section aria-labelledby="can-review" className="space-y-3">
        <h2 id="can-review" className="text-lg font-bold">
          {m.canTitle}
        </h2>
        <p className="text-sm text-muted">{m.canIntro}</p>
        {mine.can_review.length === 0 ? (
          <p>{m.canNone}</p>
        ) : (
          <ul className="space-y-3">
            {mine.can_review.map((open) => (
              <li key={open.ad.id}>
                <Card className="space-y-2">
                  <p className="font-semibold [overflow-wrap:anywhere]">{open.ad.title}</p>
                  <p className="text-sm text-muted">
                    {open.seller.name ?? t.reviews.unnamed}
                    {" · "}
                    {fill(open.via === "chat" ? m.viaChat : m.viaReveal, { date: formatDate(open.contacted_at, locale) })}
                  </p>
                  <ButtonLink href={`${localePath(locale, "/account/reviews/new")}?ad=${open.ad.id}`} variant="secondary">
                    {m.write}
                  </ButtonLink>
                </Card>
              </li>
            ))}
          </ul>
        )}
      </section>

      <section aria-labelledby="written" className="space-y-3">
        <h2 id="written" className="text-lg font-bold">
          {m.writtenTitle}
        </h2>
        {mine.written.length === 0 ? (
          <p>{m.writtenNone}</p>
        ) : (
          <ul className="space-y-3">
            {mine.written.map((review) => (
              <li key={review.id} className="space-y-2">
                <p>
                  <Badge tone={review.status === "published" ? "verified" : review.status === "held" ? "neutral" : "caution"}>{reviewStatus(review, m)}</Badge>
                </p>
                <ReviewCard review={review} locale={locale} t={t} report={false} />
                <DeleteReview locale={locale} id={review.id} t={text} />
              </li>
            ))}
          </ul>
        )}
      </section>

      <section aria-labelledby="received" className="space-y-3">
        <h2 id="received" className="text-lg font-bold">
          {m.receivedTitle}
        </h2>
        {received.data.length === 0 ? (
          <p>{m.receivedNone}</p>
        ) : (
          <ul className="space-y-3">
            {received.data.map((review) => (
              <li key={review.id} className="space-y-2">
                <ReviewCard review={review} locale={locale} t={t} report={false} />
                <AnswerReview locale={locale} id={review.id} answer={review.reply?.body ?? null} max={received.meta.reply_max} t={text} />
              </li>
            ))}
          </ul>
        )}
        {received.meta.last_page > 1 ? (
          <nav aria-label={m.receivedTitle} className="flex flex-wrap justify-between gap-3 text-sm">
            {pageNo > 1 ? (
              <Link href={`${here}?page=${pageNo - 1}#received`} className="inline-flex min-h-11 items-center text-primary underline">
                {t.reviews.newer}
              </Link>
            ) : (
              <span />
            )}
            {pageNo < received.meta.last_page ? (
              <Link href={`${here}?page=${pageNo + 1}#received`} className="inline-flex min-h-11 items-center text-primary underline">
                {t.reviews.older}
              </Link>
            ) : null}
          </nav>
        ) : null}
      </section>
    </div>
  );
}
