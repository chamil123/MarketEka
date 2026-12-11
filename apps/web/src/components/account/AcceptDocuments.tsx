"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { CheckboxField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";
import { safeNextPath } from "@/lib/auth/redirect";

export type PendingDocument = { kind: "terms" | "privacy"; version: number; title: string; summary: string | null };

type Text = Dictionary["accept"] & { whatChanged: string; network: string; unknown: string };

/**
 * Acceptance of the documents in force (K-1-13, 06 §9): one box per document, and the age
 * declaration with the first acceptance of the terms. Nothing is ticked in advance. The versions
 * the member read are sent, so a version published meanwhile is shown before it is accepted.
 */
export function AcceptDocuments({ locale, documents, askAge, t }: { locale: Locale; documents: PendingDocument[]; askAge: boolean; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const [accepted, setAccepted] = useState<Record<string, boolean>>({});
  const [age, setAge] = useState(false);
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);

  const ready = documents.every((document) => accepted[document.kind]) && (!askAge || age);

  async function accept() {
    setBusy(true);
    setFailure(null);
    try {
      const versions = Object.fromEntries(documents.map((document) => [document.kind, document.version]));
      const { data, error, response } = await api.POST("/me/consents/accept", { body: { versions, age_confirmed: askAge ? age : undefined } });
      if (data) {
        window.location.assign(safeNextPath(new URLSearchParams(window.location.search).get("next"), locale));
        return;
      }
      setFailure(describeFailure(error, t.unknown, ["age_confirmed"]));
      // A newer version came while the page was open: show it.
      if (response.status === 409) router.refresh();
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  return (
    <form
      noValidate
      className="space-y-5"
      onSubmit={(event) => {
        event.preventDefault();
        if (ready) void accept();
      }}
    >
      <p>{t.intro}</p>
      {failure && failure.field !== "age_confirmed" ? (
        <Banner tone="danger" role="alert">
          {failure.message}
        </Banner>
      ) : null}

      {documents.map((document) => (
        <div key={document.kind} className="space-y-2 rounded-xl border border-line p-3">
          <p className="flex flex-wrap items-baseline justify-between gap-2">
            <span className="font-semibold">{document.title}</span>
            <Link href={localePath(locale, `/${document.kind}`)} target="_blank" className="text-primary underline">
              {t.read}
            </Link>
          </p>
          {document.summary ? (
            <Banner title={t.whatChanged} className="text-sm">
              {document.summary}
            </Banner>
          ) : null}
          <CheckboxField
            id={`accept-${document.kind}`}
            label={fill(t.document, { title: document.title })}
            checked={Boolean(accepted[document.kind])}
            onChange={(event) => setAccepted({ ...accepted, [document.kind]: event.target.checked })}
          />
        </div>
      ))}

      {askAge ? (
        <CheckboxField
          id="accept-age"
          label={t.age}
          checked={age}
          error={failure?.field === "age_confirmed" ? failure.message : undefined}
          onChange={(event) => setAge(event.target.checked)}
        />
      ) : null}

      <div className="flex flex-col gap-2 sm:flex-row">
        <Button type="submit" size="lg" busy={busy} disabled={!ready}>
          {busy ? t.saving : t.continue}
        </Button>
        <Link href={localePath(locale)} className="inline-flex min-h-12 items-center justify-center rounded-xl px-4 text-primary hover:bg-surface">
          {t.later}
        </Link>
      </div>
    </form>
  );
}
