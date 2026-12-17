import type { components, operations } from "./schema";

/*
 * The lead inbox's types and values (K-5-04), without anything of the server: the inbox's client
 * parts (status, who answers) use them too. Reading the inbox is in business.ts.
 */

export type LeadsPage = operations["v1.business.leads.index"]["responses"][200]["content"]["application/json"];
export type Lead = components["schemas"]["LeadResource"];
export type LeadStatus = Lead["status"];
export type LeadSource = Lead["sources"][number]["source"];
export type LeadSummary = LeadsPage["meta"]["summary"];
export type LeadTeammate = LeadsPage["meta"]["team"][number];

export const LEAD_STATUSES = ["new", "contacted", "closed"] as const satisfies readonly LeadStatus[];
export const LEAD_SOURCES = ["chat", "phone", "whatsapp"] as const satisfies readonly LeadSource[];

/** The inbox's filters, as its address carries them: `assignee` is "mine", "unassigned" or a team member's id; `ad` an ad's id. */
export type LeadFilters = { status?: LeadStatus; source?: LeadSource; assignee?: string; ad?: string; page?: number };

/** "none": in no business's team; "notVerified": the member's business is not verified (or not open). */
export type LeadsAnswer =
  | { status: "ok"; leads: LeadsPage }
  | { status: "guest" }
  | { status: "none" }
  | { status: "notVerified" }
  | { status: "closed" }
  | { status: "unavailable" };
