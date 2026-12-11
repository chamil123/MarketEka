import { isLocale, LOCALES } from "@/i18n/config";
import { getDictionary } from "@/i18n/dictionaries";
import { webManifest } from "@/lib/pwa/manifest";

export function generateStaticParams() {
  return LOCALES.map((lang) => ({ lang }));
}

/**
 * The web app manifest of one language (K-4-23): /{lang}/manifest.webmanifest, linked from every
 * page of that language. Built once, at build time: it reads nothing about the request.
 */
export async function GET(_request: Request, { params }: { params: Promise<{ lang: string }> }): Promise<Response> {
  const { lang } = await params;
  if (!isLocale(lang)) return new Response("Not found", { status: 404 });

  return new Response(JSON.stringify(webManifest(lang, getDictionary(lang))), {
    headers: { "Content-Type": "application/manifest+json; charset=utf-8" },
  });
}
