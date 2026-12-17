"use client";

import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Button } from "@/components/ui/Button";
import { TextField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import { newKey } from "@/lib/chat/key";

type Text = Dictionary["chat"]["offer"] & { unknown: string };
type Api = Pick<ReturnType<typeof browserApi>, "POST">;

/**
 * The price typed as whole rupees: digits, with the commas and spaces people type in a price.
 * Null for anything else (decimals, letters, nothing); the API holds the bounds.
 */
export function rupees(typed: string): number | null {
  const digits = typed.replace(/[\s,]/g, "");
  if (!/^[0-9]{1,12}$/.test(digits)) return null;
  const amount = Number(digits);
  return amount >= 1 ? amount : null;
}

/** One try at making an offer: null when the API has it, otherwise what to tell the member. */
export async function sendOffer(api: Api, conversationId: string, amount: number, key: string, t: Pick<Text, "failed" | "unknown">): Promise<string | null> {
  try {
    const { data, error, response } = await api.POST("/conversations/{id}/offers", {
      params: { path: { id: conversationId } },
      body: { amount, client_key: key },
      signal: AbortSignal.timeout(15_000),
    });
    if (data) return null;
    if (response.status >= 500 || response.status === 408 || response.status === 419) return t.failed;
    return isApiError(error) ? error.error.message : t.unknown;
  } catch {
    return t.failed;
  }
}

/** One try at answering an offer: null when the API has it, otherwise what to tell the member. */
export async function answerOffer(api: Api, conversationId: string, offerId: string, answer: "accept" | "decline", t: Pick<Text, "failed" | "unknown">): Promise<string | null> {
  try {
    const { data, error, response } = await api.POST(answer === "accept" ? "/conversations/{id}/offers/{message}/accept" : "/conversations/{id}/offers/{message}/decline", {
      params: { path: { id: conversationId, message: offerId } },
      signal: AbortSignal.timeout(15_000),
    });
    if (data) return null;
    if (response.status >= 500 || response.status === 408 || response.status === 419) return t.failed;
    return isApiError(error) ? error.error.message : t.unknown;
  } catch {
    return t.failed;
  }
}

/**
 * "Make an offer" under the message box (K-5-13, BUY-04), while the `chat_offers` switch is on and
 * the ad is on the site: a price in whole rupees, sent as a message of its own. The words beside
 * it say what an offer is not: a payment. Closed until asked for, so the message box stays first.
 */
export function OfferBox({ locale, conversationId, t }: { locale: Locale; conversationId: string; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const [typed, setTyped] = useState("");
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  // The same key for a second try of the same offer, so it is stored once.
  const [key, setKey] = useState(newKey);

  async function send() {
    const amount = rupees(typed);
    if (amount === null) {
      setProblem(t.invalid);
      return;
    }
    setBusy(true);
    const failed = await sendOffer(api, conversationId, amount, key, t);
    setBusy(false);
    setProblem(failed);
    if (failed === null) {
      setTyped("");
      setKey(newKey());
      router.refresh();
    }
  }

  return (
    <details className="rounded-xl border border-line">
      <summary className="flex min-h-11 cursor-pointer items-center px-3 text-sm font-semibold text-primary">{t.make}</summary>
      <form
        className="space-y-2 px-3 pb-3"
        noValidate
        onSubmit={(event) => {
          event.preventDefault();
          void send();
        }}
      >
        <TextField id="chat-offer" label={t.amount} hint={t.amountHint} error={problem ?? undefined} value={typed} onChange={(event) => setTyped(event.target.value)} inputMode="numeric" autoComplete="off" maxLength={15} />
        <Button type="submit" variant="secondary" busy={busy} block>
          {busy ? t.sending : t.send}
        </Button>
      </form>
    </details>
  );
}

/** "Accept" and "Decline" under the other side's open offer (K-5-13). Accepting is not paying; the words under the answer say so. */
export function OfferAnswer({ locale, conversationId, offerId, t }: { locale: Locale; conversationId: string; offerId: string; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  async function answer(which: "accept" | "decline") {
    setBusy(true);
    setProblem(await answerOffer(api, conversationId, offerId, which, t));
    setBusy(false);
    router.refresh();
  }

  return (
    <div className="space-y-1">
      <p className="flex flex-wrap gap-2">
        <Button busy={busy} onClick={() => void answer("accept")}>
          {t.accept}
        </Button>
        <Button variant="secondary" busy={busy} onClick={() => void answer("decline")}>
          {t.decline}
        </Button>
      </p>
      {problem ? (
        <p role="alert" className="text-sm text-danger">
          {problem}
        </p>
      ) : null}
    </div>
  );
}
