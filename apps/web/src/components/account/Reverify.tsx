"use client";

import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { TextField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";
import { codeDigits } from "@/lib/auth/phone";

export type ReverifyText = Dictionary["account"]["data"]["verify"] & { neverShare: string; network: string; unknown: string };

/**
 * "Confirm it is you" before a sensitive step (TRS-11; 12 §1.3): a fresh code to the member's own
 * verified number, or to their verified email when they have no number (K-1-12)
 * (POST /me/verify-again), typed here (POST /me/verify-again/confirm). This device may then
 * download the member's data, change their email or close the account for a few minutes. The code is
 * typed only on this page; the warning never to share it stays beside the field (BR11).
 */
export function Reverify({ locale, t, onVerified, onCancel }: { locale: Locale; t: ReverifyText; onVerified: () => void; onCancel: () => void }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [sentTo, setSentTo] = useState<{ to: string; byEmail: boolean } | null>(null);
  const [code, setCode] = useState("");
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);

  async function send() {
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/me/verify-again", { body: {} });
      if (data) setSentTo(data.data.phone ? { to: data.data.phone, byEmail: false } : { to: data.data.email ?? "", byEmail: true });
      else setFailure(describeFailure(error, t.unknown));
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  async function confirm() {
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/me/verify-again/confirm", { body: { code } });
      if (data) {
        onVerified();
        return;
      }
      setFailure(describeFailure(error, t.unknown, ["code"]));
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  return (
    <div className="space-y-3 rounded-xl border border-line p-3">
      <h3 className="font-semibold">{t.title}</h3>
      {failure && !failure.field ? (
        <Banner tone="danger" role="alert">
          {failure.message}
        </Banner>
      ) : null}
      {sentTo === null ? (
        <p className="text-sm text-muted">{t.intro}</p>
      ) : (
        <>
          <p>{sentTo.byEmail ? fill(t.sentToEmail, { email: sentTo.to }) : fill(t.sentTo, { phone: sentTo.to })}</p>
          <TextField
            id="reverify-code"
            inputMode="numeric"
            autoComplete="one-time-code"
            label={t.code}
            error={failure?.field === "code" ? failure.message : undefined}
            value={code}
            onChange={(event) => setCode(codeDigits(event.target.value))}
          />
          <Banner tone="caution">{t.neverShare}</Banner>
        </>
      )}
      <div className="flex flex-wrap gap-2">
        {sentTo === null ? (
          <Button variant="secondary" busy={busy} onClick={() => void send()}>
            {busy ? t.sending : t.send}
          </Button>
        ) : (
          <Button variant="secondary" busy={busy} disabled={code.length !== 6} onClick={() => void confirm()}>
            {busy ? t.confirming : t.confirm}
          </Button>
        )}
        <Button variant="ghost" disabled={busy} onClick={onCancel}>
          {t.cancel}
        </Button>
      </div>
    </div>
  );
}
