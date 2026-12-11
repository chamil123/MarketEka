import type { Metadata } from "next";
import { Suspense } from "react";
import { AcceptDocuments, type PendingDocument } from "@/components/account/AcceptDocuments";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import { getDictionary, type Dictionary } from "@/i18n/dictionaries";
import { pageLocale, pageMetadata } from "@/i18n/page";
import { localePath } from "@/i18n/paths";
import { getConsents } from "@/lib/api/me";
import { signInPath } from "@/lib/auth/redirect";

export async function generateMetadata({ params }: PageProps<"/[lang]/account/terms">): Promise<Metadata> {
  return pageMetadata(params, "/account/terms", (lang) => getDictionary(lang).accept.title, { robots: { index: false, follow: true } });
}

/**
 * Where a member accepts the terms of use and the privacy notice in force (K-1-13): after their
 * first sign-in, and again when a new version is published. The sign-in page sends them here.
 */
export default async function AcceptPage({ params }: PageProps<"/[lang]/account/terms">) {
  const lang = await pageLocale(params);
  const t = getDictionary(lang);

  return (
    <section className="mx-auto max-w-xl space-y-4">
      <h1 className="text-2xl font-bold">{t.accept.title}</h1>
      <Suspense
        fallback={
          <Card className="space-y-3" aria-busy="true">
            <span className="sr-only">{t.common.loading}</span>
            <Skeleton className="h-5 w-2/3" />
            <Skeleton className="h-16" />
            <Skeleton className="h-12 w-48" />
          </Card>
        }
      >
        <Pending locale={lang} t={t} />
      </Suspense>
    </section>
  );
}

function isDocumentKind(kind: string): kind is PendingDocument["kind"] {
  return kind === "terms" || kind === "privacy";
}

async function Pending({ locale, t }: { locale: Locale; t: Dictionary }) {
  const result = await getConsents(locale);

  if (result.status === "unavailable") {
    return (
      <Banner tone="caution" role="alert">
        {t.account.unavailable}
      </Banner>
    );
  }
  if (result.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{t.account.guest}</p>
        <ButtonLink href={signInPath(locale, localePath(locale, "/account/terms"))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }

  const { consents } = result;
  const documents: PendingDocument[] = consents.documents.flatMap(({ kind, version, title, summary }) =>
    isDocumentKind(kind) && consents.pending.includes(kind) ? [{ kind, version, title, summary }] : [],
  );

  if (documents.length === 0) {
    return (
      <Banner tone="success" action={<ButtonLink href={localePath(locale, "/account")}>{t.nav.account}</ButtonLink>}>
        {t.accept.done}
      </Banner>
    );
  }

  return (
    <Card>
      <AcceptDocuments
        locale={locale}
        documents={documents}
        askAge={!consents.age_confirmed && consents.pending.includes("terms")}
        t={{ ...t.accept, whatChanged: t.legal.whatChanged, network: t.errors.network, unknown: t.errors.unknown }}
      />
    </Card>
  );
}
