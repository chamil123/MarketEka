"use client";

import { useRouter } from "next/navigation";
import { useId, useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { TextAreaField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { APPEAL_MAX, APPEAL_MIN, appealTextFits, appealView } from "@/lib/account/appeal";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import type { MyAppeal } from "@/lib/api/posting";

type Text = Dictionary["account"]["ad"]["appeal"] & { network: string; unknown: string };

const TONE = { open: "info", upheld: "caution", overturned: "success", withdrawn: "info" } as const;

/**
 * Appealing a return or removal (K-2-19; the rules page: "you can appeal once within 14 days; a
 * different person will review it"). Offers the appeal while it can be made, then shows where it is
 * and the answer. The API decides what is allowed; this only shows it.
 */
export function AppealBox({ locale, listingId, appeal, t }: { locale: Locale; listingId: string; appeal: MyAppeal | null; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const id = useId();
  const [writing, setWriting] = useState(false);
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const view = appealView(appeal);

  async function send() {
    setBusy(true);
    setProblem(null);
    try {
      const { data, error } = await api.POST("/me/listings/{id}/appeal", { params: { path: { id: listingId } }, body: { text } });
      if (data) {
        toast(t.sent, "success");
        setWriting(false);
        router.refresh();
      } else {
        setProblem(isApiError(error) ? (error.error.fields?.text?.[0] ?? error.error.message) : t.unknown);
      }
    } catch {
      setProblem(t.network);
    }
    setBusy(false);
  }

  if (view.kind === "nothing") return null;

  if (view.kind === "closed") {
    return <p className="text-sm text-muted">{view.because === "rule" ? t.rule : t.expired}</p>;
  }

  if (view.kind === "sent") {
    const { appeal: sent } = view;
    const status = { open: fill(t.waiting, { date: formatDate(sent.sent_at, locale) }), upheld: t.upheld, overturned: t.overturned, withdrawn: t.withdrawn }[sent.status];

    return (
      <Banner tone={TONE[sent.status]} title={status}>
        <p className="font-semibold">{t.youWrote}</p>
        <p className="whitespace-pre-line">{sent.text}</p>
        {sent.outcome_note ? (
          <>
            <p className="mt-2 font-semibold">{t.answer}</p>
            <p className="whitespace-pre-line">{sent.outcome_note}</p>
          </>
        ) : null}
      </Banner>
    );
  }

  return (
    <section className="space-y-3" aria-labelledby={`${id}-title`}>
      <h2 id={`${id}-title`} className="text-lg font-semibold">
        {t.title}
      </h2>
      <p className="text-sm">{fill(t.intro, { date: formatDate(view.until, locale) })}</p>
      {problem ? (
        <Banner tone="danger" role="alert">
          {problem}
        </Banner>
      ) : null}
      {writing ? (
        <>
          <TextAreaField
            id={`${id}-text`}
            label={t.label}
            hint={fill(t.hint, { min: APPEAL_MIN, max: APPEAL_MAX })}
            value={text}
            maxLength={APPEAL_MAX}
            onChange={(event) => setText(event.target.value)}
          />
          <div className="flex flex-wrap gap-2">
            <Button busy={busy} disabled={!appealTextFits(text)} onClick={() => void send()}>
              {t.send}
            </Button>
            <Button variant="ghost" disabled={busy} onClick={() => setWriting(false)}>
              {t.cancel}
            </Button>
          </div>
        </>
      ) : (
        <Button variant="secondary" onClick={() => setWriting(true)}>
          {t.open}
        </Button>
      )}
    </section>
  );
}
