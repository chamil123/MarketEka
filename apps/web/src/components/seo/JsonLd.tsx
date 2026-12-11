import { scriptJson } from "@/lib/ads/structured";

/**
 * Structured data in the page (K-3-15). Escaped so that text from sellers cannot close the
 * script (scriptJson).
 */
export function JsonLd({ data }: { data: Record<string, unknown>[] }) {
  return <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: scriptJson(data) }} />;
}
