import { LOCALES, isLocale, type Locale } from "@/lib/api/locale";

export { LOCALES, isLocale, type Locale };

/**
 * Language for visitors who state no preference. Must match the market's default_locale in the
 * API (GET /api/v1/meta). Kept here because the proxy runs before any API call.
 */
export const DEFAULT_LOCALE: Locale = "en";

/** Cookie that remembers the visitor's last language choice (per user, server-side, comes with sign-in). */
export const LOCALE_COOKIE = "marketeka_locale";

/** hreflang values: each language version is canonical to itself (12 §3). */
export const HREFLANG: Record<Locale, string> = { en: "en-LK", si: "si-LK", ta: "ta-LK" };

/** Native names, and the short labels of the top-bar switch (09 §4: සිං / த / EN). */
export const LOCALE_NAMES: Record<Locale, { name: string; short: string }> = {
  en: { name: "English", short: "EN" },
  si: { name: "සිංහල", short: "සිං" },
  ta: { name: "தமிழ்", short: "த" },
};

/** ICU locales for dates and numbers: British English (day before month), Sri Lankan Sinhala and Tamil. */
export const INTL_LOCALE: Record<Locale, string> = { en: "en-GB", si: "si-LK", ta: "ta-LK" };
