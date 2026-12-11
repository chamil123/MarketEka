"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";
import { AddPhone, type AddPhoneText } from "@/components/post/AddPhone";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";
import type { Phone } from "@/lib/api/posting";
import { Reverify, type ReverifyText } from "./Reverify";

type Call = (api: ReturnType<typeof browserApi>) => Promise<{ error?: unknown; response: Response }>;

type RemovalText = { removing: string; removed: string; cancel: string; network: string; unknown: string; verify: ReverifyText };

export type PhoneListText = Dictionary["account"]["phones"] & { network: string; unknown: string; verify: ReverifyText; add: AddPhoneText };

/**
 * The member's numbers (security review, 9 Dec 2026): they sign in with any of them and choose
 * which go on their ads. Removing one is a sensitive step: the member is asked first, then, when
 * the API wants it, confirms it is them with a fresh code (Reverify). The API keeps one way in.
 */
export function PhoneList({ locale, phones, t }: { locale: Locale; phones: Phone[]; t: PhoneListText }) {
  const router = useRouter();
  const toast = useToast();
  const [adding, setAdding] = useState(false);

  return (
    <div className="space-y-3">
      {phones.length === 0 ? (
        <p className="text-muted">{t.none}</p>
      ) : (
        <ul className="divide-y divide-line">
          {phones.map((phone) => (
            <li key={phone.number} className="flex flex-wrap items-center justify-between gap-3 py-3">
              <span className="flex flex-wrap items-center gap-2">
                <span className="text-lg">{phone.number}</span>
                {phone.primary ? <Badge tone="verified">{t.main}</Badge> : null}
              </span>
              <RemoveWithCheck
                locale={locale}
                label={t.remove}
                question={fill(t.removeQuestion, { phone: phone.number })}
                confirmLabel={t.removeConfirm}
                t={t}
                call={(api) => api.POST("/me/phones/remove", { body: { phone: phone.number } })}
              />
            </li>
          ))}
        </ul>
      )}
      {adding ? (
        <AddPhone
          locale={locale}
          t={t.add}
          onCancel={() => setAdding(false)}
          onAdded={() => {
            setAdding(false);
            toast(t.add.added, "success");
            router.refresh();
          }}
        />
      ) : (
        <Button variant="secondary" onClick={() => setAdding(true)}>
          {t.add.addNumber}
        </Button>
      )}
    </div>
  );
}

/** Removes the member's email address, and the Google sign-in through it (K-1-12). */
export function RemoveEmail({ locale, email, t }: { locale: Locale; email: string; t: Dictionary["account"]["emailSection"] & Omit<RemovalText, "cancel"> }) {
  return <RemoveWithCheck locale={locale} label={t.remove} question={fill(t.removeQuestion, { email })} confirmLabel={t.remove} t={t} call={(api) => api.DELETE("/me/email")} />;
}

/**
 * A remove button that asks first. When the API answers reverification_required, a fresh code to
 * the member (Reverify), then the same call again. The page is drawn again after (router.refresh).
 */
function RemoveWithCheck({ locale, label, question, confirmLabel, t, call }: { locale: Locale; label: string; question: string; confirmLabel: string; t: RemovalText; call: Call }) {
  const router = useRouter();
  const toast = useToast();
  const [step, setStep] = useState<"idle" | "asking" | "verifying">("idle");
  const [busy, setBusy] = useState(false);
  const [pending, startTransition] = useTransition();
  const [error, setError] = useState<string | null>(null);

  async function run() {
    setBusy(true);
    setError(null);
    try {
      const { error: body, response } = await call(browserApi(locale));
      if (response.ok) {
        setStep("idle");
        toast(t.removed, "success");
        startTransition(() => router.refresh());
      } else {
        const problem = describeFailure(body, t.unknown);
        if (problem.code === "reverification_required") setStep("verifying");
        else setError(problem.message);
      }
    } catch {
      setError(t.network);
    }
    setBusy(false);
  }

  if (step === "verifying") {
    return (
      <div className="w-full">
        <Reverify
          locale={locale}
          t={t.verify}
          onVerified={() => {
            setStep("asking");
            void run();
          }}
          onCancel={() => setStep("idle")}
        />
      </div>
    );
  }

  if (step === "asking") {
    return (
      <div className="w-full space-y-3 rounded-xl border border-line p-3">
        <p>{question}</p>
        {error ? (
          <Banner tone="danger" role="alert">
            {error}
          </Banner>
        ) : null}
        <div className="flex flex-wrap gap-2">
          <Button variant="danger" busy={busy || pending} onClick={() => void run()}>
            {busy || pending ? t.removing : confirmLabel}
          </Button>
          <Button variant="ghost" disabled={busy} onClick={() => setStep("idle")}>
            {t.cancel}
          </Button>
        </div>
      </div>
    );
  }

  return (
    <Button size="sm" variant="secondary" onClick={() => setStep("asking")}>
      {label}
    </Button>
  );
}
