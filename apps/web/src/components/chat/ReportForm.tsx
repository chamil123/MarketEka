"use client";

import { useMemo, useState } from "react";
import { Button, ButtonLink } from "@/components/ui/Button";
import { CheckboxField, TextAreaField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";
import type { ReportReason, ReportTarget } from "@/lib/api/reports";

/** The form's words: the chat's report texts, with what fits the thing reported and the way back. */
export type ReportText = Pick<
  Dictionary["chat"],
  | "reportReason"
  | "reportChoose"
  | "reportDetails"
  | "reportDetailsHint"
  | "reportAlsoBlock"
  | "reportAlsoBlockHint"
  | "reportSend"
  | "reportSending"
  | "reportSent"
  | "reportSentBody"
  | "reportRef"
  | "reportBlocked"
> & { back: string; network: string; unknown: string };

/**
 * Reporting what a member came across (TRS-01): the other person of a conversation (K-4-07), or an
 * ad (K-4-08). What happened, chosen from the API's reasons in the page's language; the member's
 * own words, needed for "something else"; and, for a conversation, a block at the same time if they
 * wish (never ticked for them). Then a thank-you with the report's reference. The API checks
 * everything and its messages are shown as they come (such as "You cannot report your own ad").
 */
export function ReportForm({
  locale,
  target,
  id,
  message = null,
  name,
  reasons,
  canBlock,
  back,
  t,
}: {
  locale: Locale;
  target: ReportTarget;
  /** The conversation's or the ad's public id. */
  id: string;
  /** A conversation's one message reported, which the other person wrote (K-4-08). */
  message?: string | null;
  /** Who is reported: named in the offer to block them. */
  name: string;
  reasons: ReportReason[];
  /** A conversation's member may block the other person too: not already blocked, and their account still there. */
  canBlock: boolean;
  /** The address to go back to: the conversation, or the ad. */
  back: string;
  t: ReportText;
}) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [reason, setReason] = useState<ReportReason["key"] | null>(null);
  const [details, setDetails] = useState("");
  const [alsoBlock, setAlsoBlock] = useState(false);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<Failure | null>(null);
  const [sent, setSent] = useState<{ reference: string; blocked: boolean } | null>(null);
  const chosen = reasons.find((r) => r.key === reason);
  const offerBlock = target === "conversation" && canBlock;

  async function send() {
    if (reason === null) {
      setProblem({ code: "choose", message: t.reportChoose, field: "reason" });
      return;
    }
    setBusy(true);
    setProblem(null);
    try {
      const { data, error } = await api.POST("/reports", { body: { target, id, reason, details: details.trim() === "" ? null : details, message } });
      if (!data) {
        setProblem(describeFailure(error, t.unknown, ["reason", "details"]));
        setBusy(false);
        return;
      }
      let blocked = false;
      if (offerBlock && alsoBlock) {
        const { response } = await api.POST("/conversations/{id}/block", { params: { path: { id } } });
        blocked = response.ok;
      }
      setSent({ reference: data.data.id, blocked });
    } catch {
      setProblem({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  if (sent) {
    return (
      <div role="status" className="space-y-3">
        <p className="text-lg font-semibold">{t.reportSent}</p>
        <p>{t.reportSentBody}</p>
        {sent.blocked ? <p>{fill(t.reportBlocked, { name })}</p> : null}
        <p className="text-sm text-muted">{fill(t.reportRef, { ref: sent.reference })}</p>
        <ButtonLink href={back} variant="secondary">
          {t.back}
        </ButtonLink>
      </div>
    );
  }

  return (
    <form
      noValidate
      className="space-y-5"
      onSubmit={(event) => {
        event.preventDefault();
        void send();
      }}
    >
      <ReasonChoice reasons={reasons} chosen={reason} onChoose={setReason} legend={t.reportReason} error={problem?.field === "reason" ? problem.message : undefined} />

      <TextAreaField
        id="report-details"
        label={t.reportDetails}
        hint={t.reportDetailsHint}
        value={details}
        onChange={(event) => setDetails(event.target.value)}
        required={chosen?.needs_details === true}
        rows={4}
        error={problem?.field === "details" ? problem.message : undefined}
      />

      {offerBlock ? (
        <CheckboxField id="report-block" label={fill(t.reportAlsoBlock, { name })} hint={t.reportAlsoBlockHint} checked={alsoBlock} onChange={(event) => setAlsoBlock(event.target.checked)} />
      ) : null}

      {problem && !problem.field ? (
        <p role="alert" className="text-sm text-danger">
          {problem.message}
        </p>
      ) : null}

      <Button type="submit" busy={busy} block size="lg">
        {busy ? t.reportSending : t.reportSend}
      </Button>
    </form>
  );
}

/** The reasons as one radio group: each row is the touch target, and an error is tied to the group. */
export function ReasonChoice({
  reasons,
  chosen,
  onChoose,
  legend,
  error,
}: {
  reasons: ReportReason[];
  chosen: string | null;
  onChoose: (key: ReportReason["key"]) => void;
  legend: string;
  error?: string;
}) {
  return (
    <fieldset className="space-y-1" aria-describedby={error ? "report-reason-error" : undefined}>
      <legend className="mb-1 font-semibold">{legend}</legend>
      {reasons.map((reason) => (
        <label key={reason.key} htmlFor={`report-reason-${reason.key}`} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl py-1.5">
          <input
            id={`report-reason-${reason.key}`}
            type="radio"
            name="reason"
            value={reason.key}
            checked={chosen === reason.key}
            onChange={() => onChoose(reason.key)}
            className="size-5 shrink-0 accent-primary"
          />
          <span>{reason.label}</span>
        </label>
      ))}
      {error ? (
        <p id="report-reason-error" className="text-sm font-medium text-danger">
          {error}
        </p>
      ) : null}
    </fieldset>
  );
}
