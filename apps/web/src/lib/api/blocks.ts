import type { Locale } from "./locale";
import type { operations } from "./schema";
import { serverApi } from "./server";

export type BlockedMember = operations["v1.messaging.blocks.index"]["responses"][200]["content"]["application/json"]["data"][number];

export type BlocksAnswer = { status: "ok"; blocked: BlockedMember[] } | { status: "guest" } | { status: "unavailable" };

/**
 * The members the signed-in member blocked in chat (K-4-07; GET /me/blocks), the latest first.
 * Reads cookies: call inside <Suspense>.
 */
export async function getBlocks(locale: Locale): Promise<BlocksAnswer> {
  const api = await serverApi(locale);

  try {
    const { data, response } = await api.GET("/me/blocks", { signal: AbortSignal.timeout(5000) });
    if (response.status === 401) return { status: "guest" };
    if (!data) return { status: "unavailable" };

    return { status: "ok", blocked: data.data };
  } catch {
    return { status: "unavailable" };
  }
}
