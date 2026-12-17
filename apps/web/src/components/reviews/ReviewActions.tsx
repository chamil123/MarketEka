"use client";

import { useRouter } from "next/navigation";
import { useId, useMemo, useState } from "react";
import { Button } from "@/components/ui/Button";
import { TextAreaField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";

type Text = Dictionary["reviews"]["mine"] & { network: string; unknown: string };

/** Deleting one's own review (K-5-09), after saying what that means. */
export function DeleteReview({ locale, id, t }: { locale: Locale; id: string; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [asking, setAsking] = useState(false);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  async function remove() {
    setBusy(true);
    setProblem(null);
    try {
      const { response } = await api.DELETE("/me/reviews/{id}", { params: { path: { id } } });
      if (response.ok) {
        toast(t.deleted, "success");
        setAsking(false);
        router.refresh();
      } else {
        setProblem(t.unknown);
      }
    } catch {
      setProblem(t.network);
    }
    setBusy(false);
  }

  if (!asking) {
    return (
      <Button variant="ghost" size="sm" onClick={() => setAsking(true)}>
        {t.delete}
      </Button>
    );
  }

  return (
    <div className="space-y-2" role="group">
      <p className="text-sm">{t.deleteConfirm}</p>
      {problem ? (
        <p role="alert" className="text-sm font-medium text-danger">
          {problem}
        </p>
      ) : null}
      <div className="flex flex-wrap gap-2">
        <Button variant="danger" size="sm" busy={busy} onClick={() => void remove()}>
          {t.delete}
        </Button>
        <Button variant="ghost" size="sm" disabled={busy} onClick={() => setAsking(false)}>
          {t.cancel}
        </Button>
      </div>
    </div>
  );
}

/**
 * The seller's answer to a review of their ad (K-5-09): written, changed or removed. Shown under the
 * review on their profile; no phone numbers, emails or links (the API checks).
 */
export function AnswerReview({ locale, id, answer, max, t }: { locale: Locale; id: string; answer: string | null; max: number; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const field = useId();
  const [open, setOpen] = useState(false);
  const [text, setText] = useState(answer ?? "");
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | undefined>();

  async function save(reply: string | null) {
    setBusy(true);
    setProblem(undefined);
    try {
      const { data, error } = await api.PUT("/me/reviews/{id}/reply", { params: { path: { id } }, body: { reply } });
      if (data) {
        toast(reply === null ? t.answerRemoved : t.answerSaved, "success");
        setOpen(false);
        router.refresh();
      } else {
        setProblem(describeFailure(error, t.unknown, ["reply"]).message);
      }
    } catch {
      setProblem(t.network);
    }
    setBusy(false);
  }

  if (!open) {
    return (
      <Button variant="secondary" size="sm" onClick={() => setOpen(true)}>
        {answer ? t.answerChange : t.answer}
      </Button>
    );
  }

  return (
    <div className="space-y-2">
      <TextAreaField
        id={field}
        label={t.answerLabel}
        hint={fill(t.answerHint, { max })}
        error={problem}
        value={text}
        maxLength={max}
        rows={3}
        onChange={(event) => setText(event.target.value)}
      />
      <div className="flex flex-wrap gap-2">
        <Button size="sm" busy={busy} disabled={text.trim() === ""} onClick={() => void save(text)}>
          {t.answerSave}
        </Button>
        {answer ? (
          <Button variant="ghost" size="sm" disabled={busy} onClick={() => void save(null)}>
            {t.answerRemove}
          </Button>
        ) : null}
        <Button variant="ghost" size="sm" disabled={busy} onClick={() => setOpen(false)}>
          {t.cancel}
        </Button>
      </div>
    </div>
  );
}
