import { NextResponse, type NextRequest } from "next/server";
import { DEFAULT_LOCALE, LOCALE_COOKIE } from "@/i18n/config";
import { pickLocale } from "@/i18n/negotiate";
import { localeOf } from "@/i18n/paths";
import { adPageStatus } from "@/lib/ads/status";
import { parseAdSegment } from "@/lib/ads/url";
import { hasSection } from "@/lib/routes/sections";
import { canonicalSearchRedirect } from "@/lib/search/redirects";

/**
 * Every public page lives under /en, /si or /ta (09 §3). A path without a language is sent to the
 * visitor's language: remembered choice, then Accept-Language, then the default. A results page
 * reached by another address goes to its own (canonicalSearchRedirect). An ad's page answers
 * with the status of the ad (K-3-17): 410 once it is gone for good, 404 when it is not on the site.
 * An address no page answers gets 404 too.
 */
export async function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;

  if (localeOf(pathname)) {
    // One address per results page (K-3-14): 308, so search engines move to it.
    const canonical = canonicalSearchRedirect(pathname, request.nextUrl.search);
    if (canonical) return NextResponse.redirect(new URL(canonical, request.url), 308);

    // The page is drawn as usual, saying it in words; the status is set here, before it streams.
    // An address no page answers: the "page not found" page, with its status (K-3-17).
    if (!hasSection(pathname)) return NextResponse.rewrite(request.nextUrl, { status: 404 });

    const ad = /^\/[a-z]{2}\/ad\/([^/]+)$/.exec(pathname);
    const parsed = ad ? parseAdSegment(ad[1]) : null;
    if (parsed && process.env.API_URL) {
      const status = await adPageStatus(parsed.id, { apiUrl: process.env.API_URL });
      if (status === 410 || status === 404) return NextResponse.rewrite(request.nextUrl, { status });
    }
    return NextResponse.next();
  }

  const locale = pickLocale({
    cookie: request.cookies.get(LOCALE_COOKIE)?.value,
    acceptLanguage: request.headers.get("accept-language"),
    fallback: DEFAULT_LOCALE,
  });

  const url = request.nextUrl.clone();
  url.pathname = `/${locale}${pathname === "/" ? "" : pathname}`;

  // 307: the target depends on the visitor, so it must not be cached as permanent
  const response = NextResponse.redirect(url, 307);
  response.headers.set("Vary", "Accept-Language, Cookie");
  return response;
}

export const config = {
  // Not for Next.js internals, the API's cache hook (/hooks), or files such as /favicon.ico and /robots.txt
  matcher: ["/((?!_next/|hooks/|.*\\..*).*)"],
};
