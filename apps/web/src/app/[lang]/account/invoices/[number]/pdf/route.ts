import { isLocale } from "@/i18n/config";
import { localePath } from "@/i18n/paths";
import { serverApi } from "@/lib/api/server";
import { signInPath } from "@/lib/auth/redirect";

const NUMBER = /^[A-Z]{1,6}-[0-9]{4}-[0-9]{6}$/;

/**
 * An invoice or credit note of the member's as a PDF file (K-6-05), in the page's language:
 * fetched from the API with the member's own session and handed on as a download. Never cached.
 */
export async function GET(_request: Request, { params }: { params: Promise<{ lang: string; number: string }> }): Promise<Response> {
  const { lang, number } = await params;
  if (!isLocale(lang) || !NUMBER.test(number)) return new Response("Not found", { status: 404 });

  try {
    const api = await serverApi(lang);
    const { data, response } = await api.GET("/me/invoices/{number}/pdf", { params: { path: { number } }, parseAs: "arrayBuffer", signal: AbortSignal.timeout(15000) });
    if (response.status === 401) {
      return new Response(null, { status: 303, headers: { Location: signInPath(lang, localePath(lang, `/account/invoices/${number}`)) } });
    }
    if (!data || !response.ok) return new Response("Not found", { status: response.status === 404 ? 404 : 502 });

    return new Response(data, {
      headers: {
        "Content-Type": "application/pdf",
        "Content-Disposition": `attachment; filename="${number}.pdf"`,
        "Cache-Control": "private, no-store",
        "X-Content-Type-Options": "nosniff",
      },
    });
  } catch {
    return new Response("The file cannot be made right now.", { status: 503 });
  }
}
