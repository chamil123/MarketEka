/**
 * Product analytics (K-4-25; 08 §14): the events the website sends, as the API's
 * config/analytics.php allows them. First-party only: they go to our API, nowhere else. They carry
 * no account, cookie or words typed: choices, short keys, yes/no and numbers.
 *
 * Sending is the app script's (`appScript` in lib/pwa/saver.ts): a random id for this browser tab,
 * a small queue, and `navigator.sendBeacon` when the page is hidden. Nothing is sent when the
 * browser asks not to be tracked (Global Privacy Control, Do Not Track), nor outside production.
 * Pages mark what to send, so public pages need no script of their own:
 *
 *   - `{...clickEvent("search.click", {...})}` on a link: sent when it is followed;
 *   - `<span hidden {...viewEvent("search.results", {...})} />`: sent once when the page shows it.
 *
 * Client components call `track()`.
 */
/** The posting form's steps, in order (09 §5.5). */
export const POSTING_STEPS = ["category", "photos", "details", "place", "check"] as const;

export type PostingStep = (typeof POSTING_STEPS)[number];

export type AnalyticsEvents = {
  "posting.step": { step: PostingStep; category?: string };
  "posting.submitted": { category?: string };
  "search.results": { results: number; page: number; words: boolean; filters: number; category?: string; sort?: "relevance" | "newest" | "price_asc" | "price_desc" };
  "search.click": { position: number; page: number };
  "ad.share": { method: "native" | "copy" | "whatsapp" | "facebook" };
  "chat.warning_shown": { warning: string };
  "chat.warning_report": { warning: string };
};

export type EventName = keyof AnalyticsEvents;

type Tracker = (name: string, props: Record<string, unknown>) => void;

/** Sends an event, through the app script, when it runs (production, and the visitor allows it). */
export function track<N extends EventName>(name: N, props: AnalyticsEvents[N]): void {
  if (typeof window === "undefined") return;
  (window as unknown as { marketekaTrack?: Tracker }).marketekaTrack?.(name, props);
}

/** Attributes for a link: the event goes when it is followed. */
export function clickEvent<N extends EventName>(name: N, props: AnalyticsEvents[N]): { "data-event": N; "data-event-props": string } {
  return { "data-event": name, "data-event-props": JSON.stringify(props) };
}

/** Attributes for a hidden element: the event goes once, when the page shows it. */
export function viewEvent<N extends EventName>(name: N, props: AnalyticsEvents[N]): { "data-event-view": N; "data-event-props": string } {
  return { "data-event-view": name, "data-event-props": JSON.stringify(props) };
}
