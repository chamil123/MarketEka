import { isLocale, LOCALES, type Locale } from "./config";

/**
 * Chooses the language for a visitor who arrives without one in the URL: their remembered choice
 * (cookie), else the best match in Accept-Language ("si-LK" counts as "si"), else the fallback.
 */
export function pickLocale(input: {
  cookie?: string | null;
  acceptLanguage?: string | null;
  fallback: Locale;
}): Locale {
  if (input.cookie && isLocale(input.cookie)) return input.cookie;

  const ranked = (input.acceptLanguage ?? "")
    .split(",")
    .map((part, index) => {
      const [tag, ...params] = part.trim().split(";");
      const q = params.map((p) => p.trim()).find((p) => p.startsWith("q="));
      return { tag: tag.toLowerCase(), q: q ? Number(q.slice(2)) : 1, index };
    })
    .filter((entry) => entry.tag !== "" && entry.q > 0 && !Number.isNaN(entry.q))
    .sort((a, b) => b.q - a.q || a.index - b.index);

  for (const { tag } of ranked) {
    const language = tag.split("-")[0];
    const match = LOCALES.find((locale) => locale === language);
    if (match) return match;
  }

  return input.fallback;
}
