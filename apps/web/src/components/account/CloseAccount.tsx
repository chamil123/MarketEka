"use client";

import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button, buttonClass } from "@/components/ui/Button";
import { CheckboxField } from "@/components/ui/Field";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";
import { Reverify, type ReverifyText } from "./Reverify";

export type CloseAccountText = Dictionary["account"]["data"]["close"] & { verify: ReverifyText; network: string; unknown: string };

/**
 * Closing the account (K-4-18; 12 §3): the member ticks that they understand, confirms it is them
 * with a fresh code, and the account closes at once (DELETE /me): ads down, every device signed
 * out, offers stopped. The page then says the day the data is erased. The member is signed out,
 * so the way on is a full page load of the home page, not a client navigation.
 */
export function CloseAccount({ locale, t }: { locale: Locale; t: CloseAccountText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [understood, setUnderstood] = useState(false);
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const [verifying, setVerifying] = useState(false);
  const [eraseOn, setEraseOn] = useState<string | null>(null);

  async function close() {
    setBusy(true);
    setFailure(null);
    try {
      const { data, error } = await api.DELETE("/me");
      if (data) {
        setEraseOn(data.data.erase_on);
      } else {
        const why = describeFailure(error, t.unknown);
        if (why.code === "reverification_required") setVerifying(true);
        else setFailure(why.message);
      }
    } catch {
      setFailure(t.network);
    }
    setBusy(false);
  }

  if (eraseOn) {
    return (
      <div className="space-y-3">
        <Banner tone="success" role="status">
          {fill(t.closed, { date: formatDate(eraseOn, locale) })}
        </Banner>
        <a href={localePath(locale)} className={buttonClass({ variant: "secondary" })}>
          {t.home}
        </a>
      </div>
    );
  }

  return (
    <div className="space-y-3">
      <Banner tone="caution">{t.warning}</Banner>
      <CheckboxField id="close-understand" label={t.understand} checked={understood} onChange={(event) => setUnderstood(event.target.checked)} />
      {failure ? (
        <Banner tone="danger" role="alert">
          {failure}
        </Banner>
      ) : null}
      {verifying ? (
        <Reverify
          locale={locale}
          t={t.verify}
          onVerified={() => {
            setVerifying(false);
            void close();
          }}
          onCancel={() => setVerifying(false)}
        />
      ) : (
        <Button variant="danger" busy={busy} disabled={!understood || busy} onClick={() => void close()}>
          {busy ? t.closing : t.start}
        </Button>
      )}
    </div>
  );
}
