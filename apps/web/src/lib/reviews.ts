import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount } from "@/i18n/format";

type Summary = { count: number; average: number | null } | null | undefined;

/** Five stars, the given ones filled: "★★★★☆". Out-of-range ratings are clamped. */
export function starsOf(rating: number): string {
  const filled = Math.min(5, Math.max(0, Math.round(rating)));

  return "★".repeat(filled) + "☆".repeat(5 - filled);
}

/**
 * A seller's rating as one line, for their profile, their ads and their shop (K-5-09): the average
 * and how many reviews ("4.6 out of 5 · 12 reviews"), only the count while there are too few for an
 * average, and nothing at all with no reviews or while reviews are off. `label` reads it whole.
 * Digits are the same in every language, as for prices and counts.
 */
export function ratingLine(summary: Summary, t: Dictionary["reviews"]): { average: string | null; count: string; label: string } | null {
  if (!summary || summary.count < 1) return null;
  const count = summary.count === 1 ? t.countOne : fill(t.count, { count: formatCount(summary.count) });
  if (summary.average === null) return { average: null, count, label: count };
  const average = summary.average.toFixed(1);

  return { average: fill(t.rated, { average }), count, label: fill(t.ratedLabel, { average, count: formatCount(summary.count) }) };
}

/** The share of all reviews that gave this rating, as a whole percentage for a bar's width. */
export function shareOf(reviews: number, total: number): number {
  return total > 0 ? Math.round((reviews / total) * 100) : 0;
}

/** Where a review the member wrote stands, in their words. */
export function reviewStatus(review: { status: string; rule: { code: string; title: string } | null }, t: Dictionary["reviews"]["mine"]): string {
  if (review.status === "hidden") return fill(t.hidden, { code: review.rule?.code ?? "", title: review.rule?.title ?? "" });

  return review.status === "held" ? t.held : t.published;
}

/** Ticks or unticks one of the offered words, keeping at most `max` ticked (a new one past it is ignored). */
export function pickTag(ticked: string[], tag: string, max: number): string[] {
  if (ticked.includes(tag)) return ticked.filter((one) => one !== tag);

  return ticked.length >= max ? ticked : [...ticked, tag];
}
