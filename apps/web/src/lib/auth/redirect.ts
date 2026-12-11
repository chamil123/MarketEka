import { localeOf, localePath } from "@/i18n/paths";
import type { Locale } from "@/i18n/config";

const ORIGIN = "https://marketeka.invalid";

/**
 * Where to go after signing in. Only a path inside this site's language trees is accepted, never a
 * full URL or a protocol-relative one ("//evil.example"), so the sign-in page cannot be used to send
 * people elsewhere (12 §1.6, open redirects). Anything else, including the sign-in pages themselves
 * (the page and Google's return to it), goes to the account page.
 */
export function safeNextPath(next: string | null | undefined, locale: Locale): string {
  const fallback = localePath(locale, "/account");
  if (!next || !next.startsWith("/") || next.startsWith("//") || next.includes("\\")) return fallback;
  if (/[\u0000-\u001f\u007f]/.test(next)) return fallback;

  let url: URL;
  try {
    url = new URL(next, ORIGIN);
  } catch {
    return fallback;
  }
  if (url.origin !== ORIGIN || !localeOf(url.pathname) || /\/sign-in(\/|$)/.test(url.pathname)) return fallback;

  return `${url.pathname}${url.search}${url.hash}`;
}

/** The sign-in page, returning to `next` afterwards: signInPath("si", "/si/post"). */
export function signInPath(locale: Locale, next?: string): string {
  const page = localePath(locale, "/sign-in");
  return next ? `${page}?next=${encodeURIComponent(next)}` : page;
}

/**
 * Where a member goes right after signing in: to `next` (made safe), unless documents are waiting
 * for their acceptance (K-1-13). Then to the acceptance page first, which goes on to `next`.
 */
export function afterSignInPath(next: string | null | undefined, locale: Locale, pendingDocuments: readonly string[]): string {
  const target = safeNextPath(next, locale);
  if (pendingDocuments.length === 0) return target;

  return `${localePath(locale, "/account/terms")}?next=${encodeURIComponent(target)}`;
}
