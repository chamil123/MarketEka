"use client";

import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { TextField } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDateTime } from "@/i18n/format";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import type { Draft } from "@/lib/api/posting";

type Text = Dictionary["post"]["check"] & { network: string; unknown: string };

/** Sri Lanka keeps one offset all year (no summer time): a time typed there is this far ahead of UTC. */
const COLOMBO_OFFSET = "+05:30";
const COLOMBO_MS = (5 * 60 + 30) * 60 * 1000;

/** A datetime-local value ("2026-12-20T09:30") read as Sri Lanka time, for the API. */
export function colomboInstant(value: string): string {
  return `${value.length === 16 ? `${value}:00` : value}${COLOMBO_OFFSET}`;
}

/** The datetime-local value of an instant, in Sri Lanka time. */
export function colomboInput(at: Date): string {
  return new Date(at.getTime() + COLOMBO_MS).toISOString().slice(0, 16);
}

/**
 * "Post later" on the last step of posting (K-5-07, BIZ-08): a day and time in Sri Lanka, sent to
 * PUT /posting/drafts/{id}/schedule; the API sends the ad for review then, with the same checks as
 * "Post ad". A chosen time is shown with a way to drop it; a time that failed says why. New ads
 * only: a change to a live ad is saved at once.
 */
export function PostLater({ locale, draftId, schedule, t }: { locale: Locale; draftId: string; schedule: Draft["schedule"]; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [value, setValue] = useState("");
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  async function save(at: string | null) {
    setBusy(true);
    setProblem(null);
    try {
      const { data, error } = await api.PUT("/posting/drafts/{id}/schedule", { params: { path: { id: draftId } }, body: { at } });
      if (data) {
        const chosen = data.data.schedule.at;
        toast(chosen ? fill(t.laterSaved, { date: formatDateTime(chosen, locale) }) : t.laterCancelled, "success");
        setOpen(false);
        setBusy(false);
        router.refresh();
        return;
      }
      if (isApiError(error)) {
        const first = Object.values(error.error.fields ?? {})[0]?.[0];
        setProblem(error.error.code === "validation_failed" && first ? first : error.error.message);
      } else {
        setProblem(t.unknown);
      }
    } catch {
      setProblem(t.network);
    }
    setBusy(false);
  }

  return (
    <div className="space-y-3">
      {schedule.failed ? (
        <Banner tone="caution" role="status" title={t.laterFailed}>
          {schedule.failed.message}
        </Banner>
      ) : null}
      {problem ? (
        <Banner tone="danger" role="alert">
          {problem}
        </Banner>
      ) : null}
      {schedule.at ? (
        <Banner tone="info" role="status">
          <p>{fill(t.scheduled, { date: formatDateTime(schedule.at, locale) })}</p>
          <div className="mt-2">
            <Button variant="secondary" size="sm" busy={busy} onClick={() => void save(null)}>
              {t.laterCancel}
            </Button>
          </div>
        </Banner>
      ) : open ? (
        <form
          className="space-y-3 rounded-xl border border-line p-3"
          aria-label={t.laterTitle}
          onSubmit={(event) => {
            event.preventDefault();
            if (value) void save(colomboInstant(value));
          }}
        >
          <p className="font-semibold">{t.laterTitle}</p>
          <TextField
            id="post-later-at"
            type="datetime-local"
            label={t.laterAt}
            hint={t.laterHint}
            required
            min={colomboInput(new Date())}
            value={value}
            onChange={(event) => setValue(event.target.value)}
          />
          <div className="flex flex-wrap gap-2">
            <Button type="submit" busy={busy}>
              {busy ? t.laterSaving : t.laterSave}
            </Button>
            <Button variant="ghost" disabled={busy} onClick={() => setOpen(false)}>
              {t.laterClose}
            </Button>
          </div>
        </form>
      ) : (
        <Button variant="secondary" block onClick={() => setOpen(true)}>
          {t.later}
        </Button>
      )}
    </div>
  );
}
