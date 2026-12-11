import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { formatPrice } from "@/i18n/format";

/** The words for what a price is for, from the dictionary's ad.per. */
export type PeriodWords = Dictionary["ad"]["per"];

/**
 * What a rent's or a hire's price is for, in the reader's language ("per month", "මාසයකට"),
 * from the API's price.period (K-2-10). Null for a sale, and for a period this site has no
 * words for yet: better no word than a wrong one.
 */
export function periodWord(period: string | null | undefined, per: PeriodWords): string | null {
  return period != null && Object.hasOwn(per, period) ? per[period as keyof PeriodWords] : null;
}

/** The price with its period as one line of text ("Rs. 50,000 per month"), where a price is shown as plain text. */
export function formatPriceFor(price: { amount_minor: number; currency: string; period?: string | null }, locale: Locale, per: PeriodWords): string {
  const amount = formatPrice(price.amount_minor, locale, price.currency);
  const word = periodWord(price.period, per);

  return word === null ? amount : `${amount} ${word}`;
}
