import { isUlid } from "./chat";
import { LEAD_SOURCES, LEAD_STATUSES, type LeadFilters, type LeadsAnswer } from "./leads";
import type { ImportsAnswer } from "./imports";
import { TEAM_AD_STATUSES, type TeamAdFilters, type TeamAdsAnswer } from "./teamAds";
import type { Locale } from "./locale";
import type { components, operations } from "./schema";
import { serverApi } from "./server";

export type BusinessAccount = components["schemas"]["BusinessAccountResource"];
export type BusinessPlan = operations["v1.billing.my_plan"]["responses"][200]["content"]["application/json"]["data"];

export type BusinessAccountAnswer = { status: "ok"; account: BusinessAccount } | { status: "guest" } | { status: "closed" } | { status: "unavailable" };

export type Team = components["schemas"]["TeamResource"];
export type TeamMember = Team["members"][number];
export type SentInvitation = Team["invitations"][number];
export type TeamRole = Team["roles"][number];
export type TeamInvitations = components["schemas"]["InvitationsResource"];
export type ReceivedInvitation = TeamInvitations["invitations"][number];

/** "none": the member owns no business and works for none. */
export type TeamAnswer = { status: "ok"; team: Team } | { status: "none" } | { status: "guest" } | { status: "closed" } | { status: "unavailable" };

/**
 * The member's business account (K-5-01): their business, where its verification stands, and what
 * the form offers (GET /me/business). "closed" while the `business_accounts` switch is off.
 * Reads cookies: call inside <Suspense>.
 */
export async function getBusinessAccount(locale: Locale): Promise<BusinessAccountAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, error, response } = await api.GET("/me/business", { signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    if (response.status === 503 && (error as { error?: { code?: string } } | undefined)?.error?.code === "feature_off") return { status: "closed" };
    if (!data) return { status: "unavailable" };

    return { status: "ok", account: data.data };
  } catch {
    return { status: "unavailable" };
  }
}

/**
 * The plan of the member's verified business (GET /me/plan, K-6-09): which, until when, how it
 * came. Null when the member has no verified business, or the API did not answer. Reads cookies:
 * call inside <Suspense>.
 */
export async function getBusinessPlan(locale: Locale): Promise<BusinessPlan | null> {
  const api = await serverApi(locale);

  try {
    const { data } = await api.GET("/me/plan", { signal: AbortSignal.timeout(5000) });
    return data ? data.data : null;
  } catch {
    return null;
  }
}

/**
 * The member's team (K-5-02, GET /me/business/team): everyone in it with their role and a masked
 * number, and for the owner the invitations waiting. "none" when they own no business and work for
 * none; "closed" while the `business_accounts` switch is off. Reads cookies: call inside <Suspense>.
 */
export async function getTeam(locale: Locale): Promise<TeamAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, error, response } = await api.GET("/me/business/team", { signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    const code = (error as { error?: { code?: string } } | undefined)?.error?.code;
    if (response.status === 503 && code === "feature_off") return { status: "closed" };
    if (response.status === 404 && code === "no_team") return { status: "none" };
    if (!data) return { status: "unavailable" };

    return { status: "ok", team: data.data };
  } catch {
    return { status: "unavailable" };
  }
}

/**
 * The invitations to a team waiting for the member (K-5-02, GET /me/business/invitations), and
 * whether they may accept one now. Null for a guest, while business accounts are closed, or when
 * the API did not answer. Reads cookies: call inside <Suspense>.
 */
export async function getInvitations(locale: Locale): Promise<TeamInvitations | null> {
  const api = await serverApi(locale);

  try {
    const { data } = await api.GET("/me/business/invitations", { signal: AbortSignal.timeout(5000) });
    return data ? data.data : null;
  } catch {
    return null;
  }
}

export type { Lead, LeadFilters, LeadsAnswer, LeadSource, LeadsPage, LeadStatus, LeadSummary, LeadTeammate } from "./leads";
export { LEAD_SOURCES, LEAD_STATUSES } from "./leads";

/** Reads the filters from the page's address, dropping anything the API would refuse. */
export function leadFilters(query: Record<string, string | string[] | undefined>): LeadFilters {
  const one = (key: string): string | undefined => (typeof query[key] === "string" ? (query[key] as string) : undefined);
  const status = LEAD_STATUSES.find((value) => value === one("status"));
  const source = LEAD_SOURCES.find((value) => value === one("source"));
  const assignee = one("assignee");
  const ad = one("ad");
  const page = Math.max(1, Math.floor(Number(one("page")) || 1));

  return {
    ...(status ? { status } : {}),
    ...(source ? { source } : {}),
    ...(assignee === "mine" || assignee === "unassigned" || (assignee && isUlid(assignee)) ? { assignee } : {}),
    ...(ad && isUlid(ad) ? { ad } : {}),
    ...(page > 1 ? { page } : {}),
  };
}

/**
 * The lead inbox of the member's business (K-5-04, GET /me/business/leads): a page of the leads
 * they may see, the counts per status and the overview. Reads cookies: call inside <Suspense>.
 */
export async function getLeads(locale: Locale, filters: LeadFilters): Promise<LeadsAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, error, response } = await api.GET("/me/business/leads", { params: { query: filters }, signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    const code = (error as { error?: { code?: string } } | undefined)?.error?.code;
    if (response.status === 503 && code === "feature_off") return { status: "closed" };
    if (response.status === 404 && code === "no_team") return { status: "none" };
    if (response.status === 409 && code === "business_not_verified") return { status: "notVerified" };
    if (!data) return { status: "unavailable" };

    return { status: "ok", leads: data };
  } catch {
    return { status: "unavailable" };
  }
}

export type { TeamAd, TeamAdFilters, TeamAdMove, TeamAdOutcome, TeamAdsAnswer, TeamAdsPage, TeamAdStatus, TeamAdsTeammate } from "./teamAds";
export { TEAM_AD_MOVES, TEAM_AD_STATUSES } from "./teamAds";

/** Reads the team's ads' filters from the page's address, dropping anything the API would refuse. */
export function teamAdFilters(query: Record<string, string | string[] | undefined>): TeamAdFilters {
  const one = (key: string): string | undefined => (typeof query[key] === "string" ? (query[key] as string) : undefined);
  const status = TEAM_AD_STATUSES.find((value) => value === one("status"));
  const category = one("category")?.trim();
  const member = one("member");
  const q = one("q")?.trim().slice(0, 100);
  const page = Math.max(1, Math.floor(Number(one("page")) || 1));

  return {
    ...(status ? { status } : {}),
    ...(category && /^[a-z0-9-]{1,120}$/.test(category) ? { category } : {}),
    ...(member && isUlid(member) ? { member } : {}),
    ...(q ? { q } : {}),
    ...(page > 1 ? { page } : {}),
  };
}

/**
 * The ads of the member's business that they manage (K-5-05, GET /me/business/ads): the whole
 * team's for the owner and managers, their own for an agent; a page of them, the counts per status
 * and what to filter by. Reads cookies: call inside <Suspense>.
 */
export async function getTeamAds(locale: Locale, filters: TeamAdFilters): Promise<TeamAdsAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, error, response } = await api.GET("/me/business/ads", { params: { query: filters }, signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    const code = (error as { error?: { code?: string } } | undefined)?.error?.code;
    if (response.status === 503 && code === "feature_off") return { status: "closed" };
    if (response.status === 404 && code === "no_team") return { status: "none" };
    if (response.status === 409 && code === "business_not_verified") return { status: "notVerified" };
    if (!data) return { status: "unavailable" };

    return { status: "ok", ads: data };
  } catch {
    return { status: "unavailable" };
  }
}

export type { ImportColumn, ImportColumns, ImportJob, ImportRow, ImportsAnswer } from "./imports";

/**
 * The member's own stock files (K-5-06, GET /me/business/imports), the newest first, without their
 * rows. Reads cookies: call inside <Suspense>.
 */
export async function getImports(locale: Locale): Promise<ImportsAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, error, response } = await api.GET("/me/business/imports", { signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    const code = (error as { error?: { code?: string } } | undefined)?.error?.code;
    if (response.status === 503 && code === "feature_off") return { status: "closed" };
    if (response.status === 404 && code === "no_team") return { status: "none" };
    if (response.status === 409 && code === "business_not_verified") return { status: "notVerified" };
    if (!data) return { status: "unavailable" };

    return { status: "ok", jobs: data.data };
  } catch {
    return { status: "unavailable" };
  }
}
