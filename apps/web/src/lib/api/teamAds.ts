import type { components, operations } from "./schema";

/*
 * The team's ads (K-5-05): types and values, without anything of the server, so the list's client
 * parts (choosing ads, the moves, new prices) use them too. Reading the list is in business.ts.
 */

export type TeamAdsPage = operations["v1.business.ads.index"]["responses"][200]["content"]["application/json"];
export type TeamAd = components["schemas"]["TeamAdResource"];
export type TeamAdStatus = TeamAd["status"];
export type TeamAdOutcome = components["schemas"]["TeamAdOutcomeResource"];
export type TeamAdsTeammate = TeamAdsPage["meta"]["team"][number];

/** The moves of the team's tools, in the order the bar shows them. */
export const TEAM_AD_MOVES = ["pause", "resume", "sold", "renew"] as const;
export type TeamAdMove = (typeof TEAM_AD_MOVES)[number];

/** The switches of the team's tools (K-5-07, POST /me/business/ads/flags), in the order the bar shows them. */
export const TEAM_AD_FLAG_SWITCHES = [
  { flag: "reserved", on: true },
  { flag: "reserved", on: false },
  { flag: "auto_renew", on: true },
  { flag: "auto_renew", on: false },
] as const;
export type TeamAdFlagSwitch = (typeof TEAM_AD_FLAG_SWITCHES)[number];

/** The statuses to filter by, in the order of My ads (09 §5.9). */
export const TEAM_AD_STATUSES = ["live", "pending_review", "returned", "paused", "sold", "expired", "removed"] as const satisfies readonly TeamAdStatus[];

/** The list's filters, as its address carries them: `category` a category's slug, `member` a team member's id, `q` words in the title. */
export type TeamAdFilters = { status?: TeamAdStatus; category?: string; member?: string; q?: string; page?: number };

/** "none": in no business's team; "notVerified": the member's business is not verified (or not open). */
export type TeamAdsAnswer =
  | { status: "ok"; ads: TeamAdsPage }
  | { status: "guest" }
  | { status: "none" }
  | { status: "notVerified" }
  | { status: "closed" }
  | { status: "unavailable" };
