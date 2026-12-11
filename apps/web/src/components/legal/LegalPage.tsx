import { Banner } from "@/components/ui/Banner";
import { EmptyState } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { getLegalDocument, type LegalKind } from "@/lib/api/legal";
import { LegalText } from "./LegalText";

/**
 * The terms of use or the privacy notice in force (K-1-13). Cached for everyone, so the page is
 * static; a newly published version shows within the hour. Until one is published, it says so.
 */
export async function LegalPage({ kind, locale, t }: { kind: LegalKind; locale: Locale; t: Dictionary }) {
  const document = await getLegalDocument(kind, locale);

  if (!document) {
    return (
      <section className="space-y-4">
        <h1 className="text-2xl font-bold">{t.legal[kind]}</h1>
        <EmptyState icon="info" title={t.soon.title}>
          {t.legal.notPublished}
        </EmptyState>
      </section>
    );
  }

  return (
    <article className="space-y-5">
      <header className="space-y-1">
        <h1 className="text-3xl font-bold">{document.title}</h1>
        {document.published_at ? (
          <p className="text-muted">{fill(t.legal.version, { version: document.version, date: formatDate(document.published_at, locale) })}</p>
        ) : null}
      </header>
      {document.summary ? <Banner title={t.legal.whatChanged}>{document.summary}</Banner> : null}
      <LegalText body={document.body} />
    </article>
  );
}
