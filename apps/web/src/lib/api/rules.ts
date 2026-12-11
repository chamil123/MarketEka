import { cacheLife } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { operations } from "./schema";

export type RuleGroup = operations["v1.catalogue.rules"]["responses"][200]["content"]["application/json"]["data"][number];

/**
 * The published posting rules by group (GET /api/v1/rules, K-2-18), in one language. The same for
 * everyone, cached for hours; an empty answer (the API did not answer) is kept for minutes only.
 */
export async function getRules(locale: Locale): Promise<RuleGroup[]> {
  "use cache";

  let groups: RuleGroup[] = [];
  try {
    const { data } = await publicApi(locale).GET("/rules", { signal: AbortSignal.timeout(3000) });
    groups = data ? data.data : [];
  } catch {
    groups = [];
  }
  if (groups.length > 0) cacheLife("hours");
  else cacheLife("minutes");

  return groups;
}
