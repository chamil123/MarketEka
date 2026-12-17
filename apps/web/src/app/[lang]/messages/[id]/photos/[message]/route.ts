import { isLocale } from "@/i18n/config";
import { localePath } from "@/i18n/paths";
import { isUlid } from "@/lib/api/chat";
import { serverApi } from "@/lib/api/server";
import { signInPath } from "@/lib/auth/redirect";

/**
 * A photo sent in one of the member's conversations (K-5-12, MSG-06): fetched from the API with
 * the member's own session and handed on. Only the people in the conversation get it; anyone else
 * gets "not found", as the API answers. `?size=thumb` is the small one the conversation shows.
 * Kept by the member's own browser for an hour, never by anything shared.
 */
export async function GET(request: Request, { params }: { params: Promise<{ lang: string; id: string; message: string }> }): Promise<Response> {
  const { lang, id, message } = await params;
  if (!isLocale(lang) || !isUlid(id) || !isUlid(message)) return new Response("Not found", { status: 404 });
  const thumb = new URL(request.url).searchParams.get("size") === "thumb";

  try {
    const api = await serverApi(lang);
    const { data, response } = await api.GET("/conversations/{id}/messages/{message}/image", {
      // `size` is read by the API but is not in its contract: it has no other values to describe.
      params: { path: { id, message }, ...(thumb ? { query: { size: "thumb" } as never } : {}) },
      parseAs: "arrayBuffer",
      signal: AbortSignal.timeout(15000),
    });
    if (response.status === 401) {
      return new Response(null, { status: 303, headers: { Location: signInPath(lang, localePath(lang, `/messages/${id}`)) } });
    }
    if (!data || !response.ok) return new Response("Not found", { status: response.status === 404 ? 404 : 502 });

    return new Response(data, {
      headers: {
        "Content-Type": "image/webp",
        "Content-Disposition": "inline",
        "Cache-Control": "private, max-age=3600",
        "X-Content-Type-Options": "nosniff",
      },
    });
  } catch {
    return new Response("The photo cannot be shown right now.", { status: 503 });
  }
}
