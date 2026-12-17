/**
 * How long the edge (Cloudflare) may keep a page (K-3-18, 10 §6), sent as `CDN-Cache-Control`.
 * That header is for the CDN only (RFC 9213), so it does not change what Next.js tells browsers
 * (`Cache-Control: private, no-store` for pages that stream).
 *
 *   home and results pages   60 s, then 60 s served stale while the edge fetches a new copy
 *   ad pages                 5 min, the same; dropped at once when the ad changes (the API's WebsiteCache)
 *   a member's own pages     never (account, posting, notifications, messages, sign-in)
 *   anything else            no instruction: the CDN follows Next.js's own headers
 *
 * Public pages hold nothing about the visitor (AGENTS.md: what is personal is fetched in the
 * browser), so one copy serves everyone, signed in or not.
 *
 * Only a page itself is kept, never a React Server Components answer (navigation inside the site:
 * the `rsc` header, the `_rsc` parameter). Those vary by the browser's state, and a request that
 * sends `rsc` without `_rsc` is answered with a redirect that must never be kept under the page's
 * own address. The proxy cannot tell them apart (Next.js removes both before it runs), so these
 * rules go to `headers()` in next.config.ts, which sees the request as sent.
 *
 * No `@/` imports here: next.config.ts imports this file before the alias exists.
 */
export const EDGE_SECONDS = { listing: 60, ad: 300, stale: 60 } as const;

// Every page that reads the member's session (serverApi): saved ads, recently viewed and saved
// searches too (security review, 9 Dec 2026), so no edge rule can ever keep one member's page for another.
export const MEMBER_AREAS = ["account", "post", "notifications", "messages", "sign-in", "design", "favourites", "recent", "search"] as const;

export const EDGE_HEADER = "CDN-Cache-Control";

type Condition = { type: "header" | "query"; key: string };
export type HeaderRule = { source: string; missing?: Condition[]; headers: { key: string; value: string }[] };

/** The value that lets the edge keep a page for `seconds`, then serve it stale for a little while it refreshes. */
export function keepFor(seconds: number): string {
  return `public, max-age=${seconds}, stale-while-revalidate=${EDGE_SECONDS.stale}`;
}

/**
 * The service worker (`public/sw.js`, K-4-13): browsers and the edge always ask for the newest
 * copy, so a fix reaches every device at its next visit; it may load scripts from this site only.
 */
export function serviceWorkerHeaders(): HeaderRule[] {
  return [
    {
      source: "/sw.js",
      headers: [
        { key: "Cache-Control", value: "no-cache" },
        { key: EDGE_HEADER, value: "no-store" },
        { key: "Content-Security-Policy", value: "default-src 'self'; script-src 'self'" },
      ],
    },
  ];
}

/** next.config.ts `headers()`: which pages the edge may keep, and for how long. */
export function edgeHeaders(): HeaderRule[] {
  const lang = ":lang(en|si|ta)";
  const areas = `:area(${MEMBER_AREAS.join("|")})`;
  const pageOnly: Condition[] = [
    { type: "header", key: "rsc" },
    { type: "query", key: "_rsc" },
  ];
  const keep = (source: string, seconds: number): HeaderRule => ({ source, missing: pageOnly, headers: [{ key: EDGE_HEADER, value: keepFor(seconds) }] });
  const never = (source: string): HeaderRule => ({ source, headers: [{ key: EDGE_HEADER, value: "no-store" }] });

  return [
    keep(`/${lang}`, EDGE_SECONDS.listing),
    keep(`/${lang}/ads/:path*`, EDGE_SECONDS.listing),
    keep(`/${lang}/ad/:ad`, EDGE_SECONDS.ad),
    never(`/${lang}/${areas}`),
    never(`/${lang}/${areas}/:path+`),
    // Reporting an ad or a seller reads the session too.
    never(`/${lang}/ad/:ad/report`),
    never(`/${lang}/seller/:id/report`),
  ];
}

/**
 * Security headers on every answer of the website (12 §1.6; security review, 9 Dec 2026):
 * HTTPS only, no type guessing, no addresses to other sites, no camera, microphone or location,
 * and no site may frame a page.
 *
 * The content security policy comes in two parts [A]:
 *   - enforced: what cannot break a page (no framing, no plugins, no <base>, forms to this site);
 *   - report-only: the full list of sources. "A CSP without inline scripts" (12 §1.6) cannot hold
 *     here: the pages are prerendered and kept at the edge, so there is no per-request nonce, and
 *     Next.js writes its own inline scripts. Scripts may therefore be inline, from this site and
 *     from Turnstile. Browsers report what the list would block; once staging shows nothing
 *     (photos from storage, the chat's live connection), the list is enforced.
 *
 * `api` is the API's origin (NEXT_PUBLIC_API_URL): data, photos and the chat's live connection.
 */
/**
 * Where a member's browser may post the checkout form (K-6-07): PayHere's live and test payment
 * pages. Card details are typed there, never on Marketeka.
 */
export const PAYMENT_PAGES = ["https://www.payhere.lk", "https://sandbox.payhere.lk"];

export function securityHeaders(api: string | undefined): HeaderRule[] {
  const apiOrigin = originOf(api);
  const live = apiOrigin ? apiOrigin.replace(/^http/, "ws") : "";
  const turnstile = "https://challenges.cloudflare.com";
  const join = (parts: string[]) => parts.filter(Boolean).join(" ");
  // Forms post only to the site, and to the payment gateway's page when a member pays (K-6-07).
  const enforced = ["frame-ancestors 'none'", "object-src 'none'", "base-uri 'none'", join(["form-action 'self'", ...PAYMENT_PAGES])];
  const sources = [
    "default-src 'self'",
    join(["script-src 'self' 'unsafe-inline'", turnstile]),
    "style-src 'self' 'unsafe-inline'",
    join(["img-src 'self' data: blob:", apiOrigin, "https:"]),
    "font-src 'self'",
    join(["connect-src 'self'", apiOrigin, live]),
    join(["frame-src", turnstile]),
    "worker-src 'self'",
    "manifest-src 'self'",
    ...enforced,
  ];

  return [
    {
      source: "/:path*",
      headers: [
        { key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" },
        { key: "X-Content-Type-Options", value: "nosniff" },
        { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
        // Location only for the site itself: "Use where I am now" on a property's or land's map pin (D28).
        { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(self), payment=(), usb=(), browsing-topics=()" },
        { key: "X-Frame-Options", value: "DENY" },
        { key: "Content-Security-Policy", value: enforced.join("; ") },
        { key: "Content-Security-Policy-Report-Only", value: sources.join("; ") },
      ],
    },
  ];
}

/** "https://api.marketeka.lk" from "https://api.marketeka.lk/api/v1"; empty when not a URL. */
function originOf(url: string | undefined): string {
  try {
    return url ? new URL(url).origin : "";
  } catch {
    return "";
  }
}
