import { describe, expect, it } from "vitest";
import { edgeHeaders, keepFor, MEMBER_AREAS, PAYMENT_PAGES, securityHeaders } from "./policy";

describe("what the edge may keep (K-3-18)", () => {
  const rules = edgeHeaders();
  const bySource = Object.fromEntries(rules.map((rule) => [rule.source, rule]));

  it("keeps the home and results pages for a minute and ad pages for five", () => {
    expect(bySource["/:lang(en|si|ta)"].headers).toEqual([{ key: "CDN-Cache-Control", value: "public, max-age=60, stale-while-revalidate=60" }]);
    expect(bySource["/:lang(en|si|ta)/ads/:path*"].headers[0].value).toBe(keepFor(60));
    expect(bySource["/:lang(en|si|ta)/ad/:ad"].headers[0].value).toBe("public, max-age=300, stale-while-revalidate=60");
  });

  it("keeps a page only when it is not a React Server Components answer", () => {
    for (const rule of rules.filter((r) => r.headers[0].value !== "no-store")) {
      expect(rule.missing).toEqual([
        { type: "header", key: "rsc" },
        { type: "query", key: "_rsc" },
      ]);
    }
  });

  it("never keeps a member's own pages, whatever the request", () => {
    const never = rules.filter((r) => r.headers[0].value === "no-store");
    const areas = "account|post|notifications|messages|sign-in|design|favourites|recent|search";
    expect(never.map((r) => r.source)).toEqual([
      `/:lang(en|si|ta)/:area(${areas})`,
      `/:lang(en|si|ta)/:area(${areas})/:path+`,
      "/:lang(en|si|ta)/ad/:ad/report",
      "/:lang(en|si|ta)/seller/:id/report",
    ]);
    expect(never.every((r) => r.missing === undefined)).toBe(true);
  });
});

describe("security headers on every page (12 §1.6)", () => {
  const [rule] = securityHeaders("https://api.marketeka.lk/api/v1");
  const header = (key: string) => rule.headers.find((h) => h.key === key)?.value ?? "";

  it("applies to every address", () => {
    expect(rule.source).toBe("/:path*");
    expect(rule.missing).toBeUndefined();
  });

  it("forbids framing, plugins and <base> outright, and sends the safe headers", () => {
    expect(header("Content-Security-Policy")).toBe(
      "frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'self' https://www.payhere.lk https://sandbox.payhere.lk",
    );
    expect(header("X-Frame-Options")).toBe("DENY");
    expect(header("X-Content-Type-Options")).toBe("nosniff");
    expect(header("Strict-Transport-Security")).toContain("max-age=31536000");
    expect(header("Referrer-Policy")).toBe("strict-origin-when-cross-origin");
    // Location for the site's own map pin only (D28); never for a frame or another site.
    expect(header("Permissions-Policy")).toContain("geolocation=(self)");
    expect(header("Permissions-Policy")).toContain("camera=()");
  });

  it("lists the API, its live connection and Turnstile as the only other sources, in report-only mode", () => {
    const policy = header("Content-Security-Policy-Report-Only");
    expect(policy).toContain("connect-src 'self' https://api.marketeka.lk wss://api.marketeka.lk");
    expect(policy).toContain("script-src 'self' 'unsafe-inline' https://challenges.cloudflare.com");
    expect(policy).toContain("frame-src https://challenges.cloudflare.com");
    expect(policy).not.toContain("unsafe-eval");
  });

  it("lets forms go only to the site and to the payment gateway's page (K-6-07)", () => {
    const formAction = header("Content-Security-Policy").split("; ").find((part) => part.startsWith("form-action"));
    expect(formAction?.split(" ").slice(1)).toEqual(["'self'", ...PAYMENT_PAGES]);
    expect(PAYMENT_PAGES.every((page) => page.startsWith("https://"))).toBe(true);
  });

  it("still works without an API address", () => {
    const [bare] = securityHeaders(undefined);
    expect(bare.headers.find((h) => h.key === "Content-Security-Policy-Report-Only")?.value).toContain("connect-src 'self';");
  });

  it("treats every page that reads the session as a member's page", () => {
    expect(MEMBER_AREAS).toEqual(expect.arrayContaining(["favourites", "recent", "search"]));
  });
});
