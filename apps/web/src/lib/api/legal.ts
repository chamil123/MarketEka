import { cacheLife } from "next/cache";
import type { Locale } from "./locale";
import { publicApi } from "./public";
import type { components, operations } from "./schema";

export type LegalKind = components["schemas"]["LegalDocumentKind"];
export type LegalDocument = operations["v1.identity.legal.show"]["responses"][200]["content"]["application/json"]["data"];

/**
 * The terms of use or the privacy notice in force (GET /api/v1/legal/{kind}), in one language.
 * The same for everyone; a newly published version shows within the hour. Null when none is
 * published yet, or when the API cannot answer.
 */
export async function getLegalDocument(kind: LegalKind, locale: Locale): Promise<LegalDocument | null> {
  "use cache";

  let document: LegalDocument | null = null;
  try {
    const { data } = await publicApi(locale).GET("/legal/{kind}", { params: { path: { kind } }, signal: AbortSignal.timeout(3000) });
    document = data ? data.data : null;
  } catch {
    document = null;
  }
  // Not published yet, or the API did not answer: look again within minutes.
  if (document) cacheLife("hours");
  else cacheLife("minutes");

  return document;
}
