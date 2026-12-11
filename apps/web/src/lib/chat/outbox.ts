import type { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";

/**
 * The messages a member has written in a conversation and the API has not yet confirmed
 * (K-4-02, chat on a weak signal).
 *
 * A message waits here, on the member's screen, from the moment they send it until the
 * conversation shows it from the API. When the connection fails, it is tried again on its own,
 * with the same key, so the API stores it once even if an earlier try did arrive. Messages go one
 * at a time, in the order written. A message the API refuses (a limit, a closed conversation)
 * stays with the API's reason until the member edits or removes it: its words are never lost.
 */
export type Outgoing = {
  /** The device's key for this message (lib/chat/key.ts). */
  key: string;
  body: string;
  /**
   * queued: to send now; sending: on its way; waiting: a try failed, the next comes later;
   * sent: the API has it, the page is being drawn again; refused: the API said no (`problem`).
   */
  state: "queued" | "sending" | "waiting" | "sent" | "refused";
  /** Tries that failed for want of a connection. */
  tries: number;
  problem?: string;
};

export type Outcome = { result: "sent" } | { result: "retry" } | { result: "refused"; problem: string };

/** How long one try may take on a weak signal before it counts as failed. */
export const SEND_TIMEOUT_MS = 20_000;

const DELAYS_MS = [2_000, 5_000, 10_000, 20_000, 30_000];

/** The wait before the next try, after `tries` failed ones: 2, 5, 10, 20 seconds, then every 30. */
export function retryDelay(tries: number): number {
  return DELAYS_MS[Math.min(Math.max(tries, 1), DELAYS_MS.length) - 1];
}

export type OutboxAction =
  /** What was kept on the device before the page was drawn anew. */
  | { type: "load"; items: readonly Outgoing[] }
  /** The member sent a new message. */
  | { type: "write"; key: string; body: string }
  | { type: "sending"; key: string }
  | { type: "result"; key: string; outcome: Outcome }
  /** Try the waiting ones now: their time came, the connection came back, or the member asked. */
  | { type: "retry" }
  /** The conversation now shows the messages with these keys: they no longer wait here. */
  | { type: "shown"; keys: readonly string[] }
  /** The member took a refused message back to edit it, or removed it. */
  | { type: "remove"; key: string };

/**
 * How the outbox changes (a React reducer: the Composer only sends and listens). An answer always
 * makes a new list, so the Composer looks for the next message to send even when the one answered
 * was shown or removed meanwhile; nothing else to change keeps the list as it is.
 */
export function outbox(items: Outgoing[], action: OutboxAction): Outgoing[] {
  const change = (key: string, to: (item: Outgoing) => Outgoing) => items.map((item) => (item.key === key ? to(item) : item));
  switch (action.type) {
    case "load":
      return [...action.items, ...items.filter((item) => !action.items.some((kept) => kept.key === item.key))];
    case "write":
      return [...items, { key: action.key, body: action.body, state: "queued", tries: 0 }];
    case "sending":
      return change(action.key, (item) => ({ ...item, state: "sending" }));
    case "result": {
      const { outcome } = action;
      return change(action.key, (item) =>
        outcome.result === "sent"
          ? { ...item, state: "sent" }
          : outcome.result === "refused"
            ? { ...item, state: "refused", problem: outcome.problem }
            : { ...item, state: "waiting", tries: item.tries + 1 },
      );
    }
    case "retry":
      return items.some((item) => item.state === "waiting") ? items.map((item) => (item.state === "waiting" ? { ...item, state: "queued" } : item)) : items;
    case "shown": {
      const shown = new Set(action.keys);
      return items.some((item) => shown.has(item.key)) ? items.filter((item) => !shown.has(item.key)) : items;
    }
    case "remove":
      return items.filter((item) => item.key !== action.key);
  }
}

/** The message to send now: the first one not yet confirmed, if it is ready. Order is kept. */
export function nextToSend(items: readonly Outgoing[]): Outgoing | null {
  const first = items.find((item) => item.state !== "sent" && item.state !== "refused");
  return first?.state === "queued" ? first : null;
}

/**
 * One try at sending a message. Sent; or try again later (no connection, too slow, the server
 * failing, or a stale CSRF token, which the next try renews); or refused, with the API's reason in
 * the page's language.
 */
export async function sendOnce(
  api: Pick<ReturnType<typeof browserApi>, "POST">,
  conversationId: string,
  item: Pick<Outgoing, "key" | "body">,
  fallback: string,
): Promise<Outcome> {
  try {
    const { data, error, response } = await api.POST("/conversations/{id}/messages", {
      params: { path: { id: conversationId } },
      body: { body: item.body, client_key: item.key },
      signal: AbortSignal.timeout(SEND_TIMEOUT_MS),
    });
    if (data) return { result: "sent" };
    if (response.status >= 500 || response.status === 408 || response.status === 419) return { result: "retry" };
    return { result: "refused", problem: isApiError(error) ? error.error.message : fallback };
  } catch {
    return { result: "retry" };
  }
}

/** Where a conversation's unconfirmed messages are kept on this device, for this tab. */
function storageKey(conversationId: string): string {
  return `marketeka.chat.outbox.${conversationId}`;
}

/**
 * The messages kept from before a reload. Kept in the tab's session storage, so they are not lost
 * when the page is drawn anew, and gone when the tab is closed. Any that were on their way are
 * tried again.
 */
export function loadOutbox(storage: Pick<Storage, "getItem"> | undefined, conversationId: string): Outgoing[] {
  try {
    const kept: unknown = JSON.parse(storage?.getItem(storageKey(conversationId)) ?? "[]");
    if (!Array.isArray(kept)) return [];
    return kept.filter(isOutgoing).map((item) => (item.state === "sending" || item.state === "waiting" ? { ...item, state: "queued" } : item));
  } catch {
    return [];
  }
}

/** Keeps what is not yet confirmed; a confirmed message is the API's to show. */
export function saveOutbox(storage: Pick<Storage, "setItem" | "removeItem"> | undefined, conversationId: string, items: readonly Outgoing[]): void {
  const open = items.filter((item) => item.state !== "sent");
  try {
    if (open.length === 0) storage?.removeItem(storageKey(conversationId));
    else storage?.setItem(storageKey(conversationId), JSON.stringify(open));
  } catch {
    // Storage full or refused: the messages stay on the screen.
  }
}

function isOutgoing(value: unknown): value is Outgoing {
  if (typeof value !== "object" || value === null) return false;
  const item = value as Record<string, unknown>;
  return (
    typeof item.key === "string" &&
    /^[0-9A-Za-z_-]{16,64}$/.test(item.key) &&
    typeof item.body === "string" &&
    typeof item.tries === "number" &&
    ["queued", "sending", "waiting", "refused"].includes(item.state as string)
  );
}
