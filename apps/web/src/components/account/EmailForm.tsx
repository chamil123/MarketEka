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
import { browserApi } from "@/lib/api/browser";
import { describeFailure, type Failure } from "@/lib/api/errors";
import { parseEmail } from "@/lib/auth/email";
import { codeDigits } from "@/lib/auth/phone";
import { Reverify, type ReverifyText } from "./Reverify";

export type EmailFormText = Dictionary["account"]["emailSection"] & {
  invalid: string;
  neverShare: string;
  network: string;
  unknown: string;
  verify: ReverifyText;
};

/**
 * The member's email address (K-1-12): a code to the address (POST /me/email), typed here
 * (POST /me/email/verify). Then they can sign in by email, and notices reach them there.
 * Replacing an address is a sensitive step: when the API asks for it, the member first confirms
 * it is them with a fresh code (Reverify), and the code to the new address follows.
 */
export function EmailForm({ locale, current, t }: { locale: Locale; current: string | null; t: EmailFormText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const [typed, setTyped] = useState("");
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [code, setCode] = useState("");
  const [failure, setFailure] = useState<Failure | null>(null);
  const [busy, setBusy] = useState(false);

  function reset() {
    setOpen(false);
    setConfirming(false);
    setTyped("");
    setSentTo(null);
    setCode("");
    setFailure(null);
  }

  async function send() {
    const email = parseEmail(typed);
    if (!email) {
      setFailure({ code: "invalid_email", message: t.invalid, field: "email" });
      return;
    }
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.POST("/me/email", { body: { email } });
      if (data) {
        setSentTo(data.data.email);
      } else {
        const problem = describeFailure(error, t.unknown, ["email"]);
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
      const { data, error } = await api.POST("/me/email/verify", { body: { email: sentTo, code } });
      if (data) {
        toast(t.saved, "success");
        reset();
        router.refresh();
        return;
      }
      const problem = describeFailure(error, t.unknown, ["code"]);
      if (problem.code === "reverification_required") {
        setSentTo(null);
        setConfirming(true);
      } else {
        setFailure(problem);
      }
    } catch {
      setFailure({ code: "network", message: t.network });
    }
    setBusy(false);
  }

  if (!open) {
    return (
      <Button variant="secondary" onClick={() => setOpen(true)}>
        {current ? t.change : t.add}
      </Button>
    );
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
        onCancel={reset}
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
          id="account-email"
          type="email"
          inputMode="email"
          autoComplete="email"
          label={t.label}
          error={failure?.field === "email" ? failure.message : undefined}
          value={typed}
          onChange={(event) => setTyped(event.target.value)}
        />
      ) : (
        <>
          <p className="break-words">{fill(t.sentTo, { email: sentTo })}</p>
          <TextField
            id="account-email-code"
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
        <Button variant="ghost" disabled={busy} onClick={reset}>
          {t.cancel}
        </Button>
      </div>
    </div>
  );
}
