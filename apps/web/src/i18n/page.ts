import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { isLocale, type Locale } from "./config";
import { alternatesFor } from "./metadata";

/** The page's language from its params, or a 404 for anything that is not en, si or ta. */
export async function pageLocale(params: Promise<{ lang: string }>): Promise<Locale> {
  const { lang } = await params;
  if (!isLocale(lang)) notFound();
  return lang;
}

/**
 * Metadata of a page that exists in all three languages: its title, and canonical and hreflang
 * links (12 §3). `path` is the sub-path shared by the languages ("/sign-in").
 */
export async function pageMetadata(
  params: Promise<{ lang: string }>,
  path: string,
  title: (locale: Locale) => string | undefined,
  extra: Metadata = {},
): Promise<Metadata> {
  const { lang } = await params;
  if (!isLocale(lang)) return {};
  const shown = title(lang);
  return { ...(shown ? { title: shown } : {}), alternates: alternatesFor(lang, path), ...extra };
}
