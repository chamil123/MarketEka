import { INTL_LOCALE, type Locale } from "./config";

/**
 * Formatting in the reader's language. Prices follow the API's App\Shared\Money\MoneyFormatter:
 * the same digit grouping in every language ("Rs. 4,850,000"), only the symbol translated.
 */
const SYMBOLS: Record<string, Record<Locale, string>> = {
  LKR: { en: "Rs.", si: "රු.", ta: "ரூ." },
};
const MINOR_UNITS: Record<string, number> = { LKR: 2 };
const grouping = new Intl.NumberFormat("en-US", { maximumFractionDigits: 0 });

/** A price from integer minor units (the API's amount_minor). Whole units unless withMinor. */
export function formatPrice(amountMinor: number, locale: Locale, currency = "LKR", withMinor = false): string {
  const units = MINOR_UNITS[currency] ?? 2;
  const factor = 10 ** units;
  const symbol = SYMBOLS[currency]?.[locale] ?? currency;
  const sign = amountMinor < 0 ? "-" : "";
  const abs = Math.abs(amountMinor);

  const number = withMinor
    ? `${grouping.format(Math.floor(abs / factor))}.${String(abs % factor).padStart(units, "0")}`
    : grouping.format(Math.round(abs / factor));

  return `${sign}${symbol} ${number}`;
}

/** A count of things ("12,480 ads"): the same digit grouping in every language, as for prices. */
export function formatCount(count: number): string {
  return grouping.format(count);
}

/** A date in the market's time zone: en "25 Jan 2027", ta "25 ஜன., 2027". */
export function formatDate(iso: string, locale: Locale, timeZone = "Asia/Colombo"): string {
  return new Intl.DateTimeFormat(INTL_LOCALE[locale], { dateStyle: "medium", timeZone }).format(new Date(iso));
}

/** A date and time in the market's time zone: en "28 Nov 2026, 10:15 am". */
export function formatDateTime(iso: string, locale: Locale, timeZone = "Asia/Colombo"): string {
  return new Intl.DateTimeFormat(INTL_LOCALE[locale], { dateStyle: "medium", timeStyle: "short", timeZone }).format(new Date(iso));
}

/**
 * A time of day the API gives in the market's time ("22:00", quiet hours), in the reader's
 * language: en "10:00 pm". No time zone: it is already the market's.
 */
export function formatClockTime(hhmm: string, locale: Locale): string {
  const [hours, minutes] = hhmm.split(":").map(Number);
  if (!Number.isInteger(hours) || !Number.isInteger(minutes)) return hhmm;
  return new Intl.DateTimeFormat(INTL_LOCALE[locale], { timeStyle: "short", timeZone: "UTC" }).format(Date.UTC(2000, 0, 1, hours, minutes));
}

const UNITS: [Intl.RelativeTimeFormatUnit, number][] = [
  ["year", 365 * 24 * 3600],
  ["month", 30 * 24 * 3600],
  ["week", 7 * 24 * 3600],
  ["day", 24 * 3600],
  ["hour", 3600],
  ["minute", 60],
];

/** How long ago: en "2 hours ago", si "පැය 2කට පෙර". */
export function formatRelative(iso: string, locale: Locale, now: Date = new Date()): string {
  const seconds = Math.round((new Date(iso).getTime() - now.getTime()) / 1000);
  const rtf = new Intl.RelativeTimeFormat(INTL_LOCALE[locale], { numeric: "auto" });

  for (const [unit, size] of UNITS) {
    if (Math.abs(seconds) >= size) return rtf.format(Math.trunc(seconds / size), unit);
  }
  return rtf.format(0, "minute");
}

/**
 * A file's size: "820 KB", "3.4 MB". KB and MB as phones write them, in every language (CLDR's
 * Sinhala abbreviations are not what people here read). A file is never shown as under 1 KB.
 */
export function formatFileSize(bytes: number): string {
  const megabyte = 1024 * 1024;
  if (bytes < megabyte) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
  return `${(bytes / megabyte).toFixed(1)} MB`;
}
