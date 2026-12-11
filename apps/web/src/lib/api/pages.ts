import { cacheLife } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { paths } from "./schema";

export type PageSummary = paths["/pages"]["get"]["responses"][200]["content"]["application/json"]["data"][number];
export type SitePage = paths["/pages/{key}"]["get"]["responses"][200]["content"]["application/json"]["data"];

/** A page: shown, not there (404), or no answer. */
export type PageAnswer = { status: "ok"; page: SitePage } | { status: "missing" } | { status: "unavailable" };

/**
 * The help centre's pages (GET /api/v1/pages?group=help, K-4-21), in one language, without their
 * bodies. Staff change them rarely: cached for hours. Null when the API cannot answer, kept for
 * minutes (as the safety centre does: a cache of seconds would make the page request-time data and
 * stop the build whenever the API is away).
 */
export async function getHelpPages(locale: Locale): Promise<PageSummary[] | null> {
  "use cache";

  let pages: PageSummary[] | null = null;
  try {
    const { data } = await publicApi(locale).GET("/pages", { params: { query: { group: "help" } }, signal: AbortSignal.timeout(3000) });
    pages = data ? data.data : null;
  } catch {
    pages = null;
  }
  if (pages === null) cacheLife("minutes");
  else cacheLife("hours");

  return pages;
}

/** One page with its body (GET /api/v1/pages/{key}): a help page, or the about page. */
export async function getPage(locale: Locale, key: string): Promise<PageAnswer> {
  "use cache";

  let answer: PageAnswer = { status: "unavailable" };
  try {
    const { data, response } = await publicApi(locale).GET("/pages/{key}", { params: { path: { key } }, signal: AbortSignal.timeout(3000) });
    if (data) answer = { status: "ok", page: data.data };
    else if (response.status === 404) answer = { status: "missing" };
  } catch {
    answer = { status: "unavailable" };
  }
  if (answer.status === "unavailable") cacheLife("minutes");
  else cacheLife("hours");

  return answer;
}

/** A page's key as the API writes them (its address): lower-case letters, digits and hyphens. */
export function isPageKey(key: string): boolean {
  return /^[a-z][a-z0-9-]{1,39}$/.test(key);
}
