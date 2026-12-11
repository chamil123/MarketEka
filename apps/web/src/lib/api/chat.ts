import type { Locale } from "./locale";
import type { MemberAnswer } from "./posting";
import type { components, paths } from "./schema";
import { serverApi } from "./server";

export type Conversation = components["schemas"]["ConversationResource"];
export type ChatMessage = components["schemas"]["MessageResource"];
export type ConversationView = paths["/conversations/{id}"]["get"]["responses"][200]["content"]["application/json"]["data"];
/** Where the member's chat is delivered live (Reverb), or null while live delivery is off. */
export type ChatLive = paths["/me/chat/live"]["get"]["responses"][200]["content"]["application/json"]["data"];
export type InboxBox = "all" | "buying" | "selling" | "unread";
export type Inbox = { conversations: Conversation[]; page: number; lastPage: number; unread: number };

export const INBOX_BOXES = ["all", "buying", "selling", "unread"] as const satisfies readonly InboxBox[];

/** A conversation's or a message's public id: a ULID. Anything else is not asked for at all. */
export function isUlid(value: string): boolean {
  return /^[0-9a-hjkmnp-tv-z]{26}$/i.test(value);
}

function failure(status: number): { status: "guest" | "paused" | "missing" | "unavailable" } {
  if (status === 401) return { status: "guest" };
  if (status === 503) return { status: "paused" };
  if (status === 404) return { status: "missing" };
  return { status: "unavailable" };
}

/**
 * The member's conversations (GET /api/v1/me/conversations, K-4-01), the latest first. Reads
 * cookies: call inside <Suspense>; never cached.
 */
export async function getInbox(locale: Locale, box: InboxBox, page: number): Promise<MemberAnswer<Inbox>> {
  const api = await serverApi(locale);
  try {
    const { data, response } = await api.GET("/me/conversations", { params: { query: { box, page } }, signal: AbortSignal.timeout(5000) });
    return data
      ? { status: "ok", value: { conversations: data.data, page: data.meta.page, lastPage: data.meta.last_page, unread: data.meta.unread } }
      : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}

/**
 * Where to hear of the member's chat live (GET /api/v1/me/chat/live, K-4-01 part 2): null when
 * live delivery is off or cannot be asked for, and the pages then ask again on a timer. Reads
 * cookies: call inside <Suspense>.
 */
export async function getChatLive(locale: Locale): Promise<ChatLive> {
  const api = await serverApi(locale);
  try {
    const { data } = await api.GET("/me/chat/live", { signal: AbortSignal.timeout(3000) });
    // The answer is { data: {...} } or { data: null }; openapi-fetch does not narrow that union.
    return (data as { data?: ChatLive } | undefined)?.data ?? null;
  } catch {
    return null;
  }
}

/** One conversation and a page of its messages (GET /api/v1/conversations/{id}). Reads cookies: call inside <Suspense>. */
export async function getConversation(locale: Locale, id: string, before?: string): Promise<MemberAnswer<ConversationView>> {
  const api = await serverApi(locale);
  try {
    const { data, response } = await api.GET("/conversations/{id}", {
      params: { path: { id }, query: before ? { before } : {} },
      signal: AbortSignal.timeout(5000),
    });
    return data ? { status: "ok", value: data.data } : failure(response.status);
  } catch {
    return { status: "unavailable" };
  }
}
