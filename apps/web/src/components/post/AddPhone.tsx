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
import type { Phone } from "@/lib/api/posting";
import { codeDigits, parseMobile } from "@/lib/auth/phone";
import { Reverify, type ReverifyText } from "@/components/account/Reverify";

export type AddPhoneText = Dictionary["post"]["place"] & { neverShare: string; phoneInvalid: string; network: string; unknown: string; verify: ReverifyText };

/**
 * Adds another number to the member's account (K-2-07): a code to that number, then it can go on
 * their ads. Answers with all their numbers, the new one chosen. A number can sign in to the
 * account, so the API first asks the member to confirm it is them (reverification_required): a
 * code to the number or address they already have (Reverify), then the code to the new number.
 */
export function AddPhone({ locale, t, onAdded, onCancel }: { locale: Locale; t: AddPhoneText; onAdded: (phones: Phone[], added: string) => void; onCancel: () => void }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [typed, setTyped] = useState("");
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [code, setCode] = useState("");
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);
  const [confirming, setConfirming] = useState(false);

  async function send() {
    const mobile = parseMobile(typed);
    if (!mobile) {
      setFailure({ code: "invalid_phone", message: t.phoneInvalid, field: "phone" });
      return;
    }
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/me/phones", { body: { phone: mobile.e164 } });
      if (data) {
        setSentTo(data.data.phone);
      } else {
        const problem = describeFailure(error, t.unknown, ["phone"]);
        if (problem.code === "reverification_required") setConfirming(true);
        else setFailure(problem);
      }
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  async function confirm() {
    if (!sentTo) return;
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/me/phones/verify", { body: { phone: sentTo, code } });
      if (data) {
        onAdded(data.data, sentTo);
        return;
      }
      const problem = describeFailure(error, t.unknown, ["code"]);
      if (problem.code === "reverification_required") {
        // The few minutes ran out while the code was on its way: confirm again, then a new code.
        setSentTo(null);
        setCode("");
        setConfirming(true);
      } else {
        setFailure(problem);
      }
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  if (confirming) {
    return (
      <Reverify
        locale={locale}
        t={t.verify}
        onVerified={() => {
          setConfirming(false);
          void send();
        }}
        onCancel={onCancel}
      />
    );
  }

  return (
    <div className="space-y-3 rounded-xl border border-line p-3">
      {failure && !failure.field ? (
        <Banner tone="danger" role="alert">
          {failure.message}
        </Banner>
      ) : null}
      {sentTo === null ? (
        <TextField
          id="add-phone"
          type="tel"
          inputMode="tel"
          label={t.newNumber}
          error={failure?.field === "phone" ? failure.message : undefined}
          value={typed}
          onChange={(event) => setTyped(event.target.value)}
        />
      ) : (
        <>
          <p>{fill(t.codeSentTo, { phone: sentTo })}</p>
          <TextField
            id="add-phone-code"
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
            {busy ? t.sending : t.sendCode}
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
