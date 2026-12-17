import Link from "next/link";
import { Icon } from "@/components/ui/Icon";
import type { Dictionary } from "@/i18n/dictionaries";
import type { Rating } from "@/lib/api/reviews";
import { ratingLine } from "@/lib/reviews";

/**
 * A seller's rating on one line (K-5-09): a star, the average and how many reviews, or only how
 * many while there are too few for an average; nothing with none, or while reviews are off.
 * `href`: where the reviews are, when they are on another page.
 */
export function RatingLine({ rating, t, href }: { rating: Rating | null | undefined; t: Dictionary["reviews"]; href?: string }) {
  const line = ratingLine(rating, t);
  if (!line) return null;

  const shown = (
    <span className="inline-flex items-center gap-1.5" aria-hidden="true">
      <Icon name="star" className="size-4 text-warning" />
      {line.average ? <span className="font-semibold text-fg">{line.average}</span> : null}
      <span>{line.average ? `· ${line.count}` : line.count}</span>
    </span>
  );

  return (
    <p className="text-sm text-muted">
      {href ? (
        <Link href={href} className="inline-flex min-h-11 items-center underline">
          {shown}
          <span className="sr-only">{line.label}</span>
        </Link>
      ) : (
        <>
          {shown}
          <span className="sr-only">{line.label}</span>
        </>
      )}
    </p>
  );
}
