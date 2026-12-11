import { cacheLife } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { paths } from "./schema";

export type SafetyTopicSummary = paths["/safety"]["get"]["responses"][200]["content"]["application/json"]["data"][number];
export type SafetyTopic = paths["/safety/{key}"]["get"]["responses"][200]["content"]["application/json"]["data"];

/** A topic of the safety centre: shown, not there (404), or no answer. */
export type SafetyTopicAnswer = { status: "ok"; topic: SafetyTopic } | { status: "missing" } | { status: "unavailable" };

/**
 * The safety centre's topics (GET /api/v1/safety, K-4-10), in one language. The policy pack's
 * texts change rarely: cached for hours. Null when the API cannot answer, kept for minutes, as
 * the rules and legal pages do: the page is built ahead of time, and Next.js counts a cache of
 * seconds as request-time data, which would stop the build whenever the API is away.
 */
export async function getSafetyTopics(locale: Locale): Promise<SafetyTopicSummary[] | null> {
  "use cache";

  let topics: SafetyTopicSummary[] | null = null;
  try {
    const { data } = await publicApi(locale).GET("/safety", { signal: AbortSignal.timeout(3000) });
    topics = data ? data.data : null;
  } catch {
    topics = null;
  }
  if (topics === null) cacheLife("minutes");
  else cacheLife("hours");

  return topics;
}

/**
 * The topic the home page shows today (K-3-11, 09 §5.1 "one safety line"): each kind of ad's
 * advice in turn, a new one each day in Sri Lanka [A]. The same for everyone; null when the API
 * has none to give, and the page keeps its own line.
 */
export async function getSafetyOfTheDay(locale: Locale): Promise<SafetyTopicSummary | null> {
  "use cache";

  const topic = topicOfTheDay((await getSafetyTopics(locale)) ?? [], new Date());
  if (topic) cacheLife("hours");
  else cacheLife("minutes");

  return topic;
}

/** Each in turn, by the day's date in Sri Lanka (Asia/Colombo). */
export function topicOfTheDay<T>(topics: readonly T[], now: Date): T | null {
  if (topics.length === 0) return null;
  const day = Date.parse(new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Colombo" }).format(now)) / 86_400_000;

  return topics[day % topics.length];
}

/** One topic with its checklist (GET /api/v1/safety/{key}). */
export async function getSafetyTopic(locale: Locale, key: string): Promise<SafetyTopicAnswer> {
  "use cache";

  let answer: SafetyTopicAnswer = { status: "unavailable" };
  try {
    const { data, response } = await publicApi(locale).GET("/safety/{key}", { params: { path: { key } }, signal: AbortSignal.timeout(3000) });
    if (data) answer = { status: "ok", topic: data.data };
    else if (response.status === 404) answer = { status: "missing" };
  } catch {
    answer = { status: "unavailable" };
  }
  if (answer.status === "unavailable") cacheLife("seconds");
  else cacheLife("hours");

  return answer;
}

/** A topic's key as the API writes them: lower-case letters and underscores. */
export function isTopicKey(key: string): boolean {
  return /^[a-z_]{1,32}$/.test(key);
}
