"use client";

import { useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";

/** Ends the website session (POST /api/v1/auth/logout), then opens the home page afresh. */
export function SignOutButton({ locale, label, busyLabel, network, unknown }: { locale: Locale; label: string; busyLabel: string; network: string; unknown: string }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function signOut() {
    setBusy(true);
    setError(null);
    try {
      const { error: body, response } = await browserApi(locale).POST("/auth/logout");
      // 401: the session had already ended; either way the visitor is signed out.
      if (response.ok || response.status === 401) {
        window.location.assign(localePath(locale));
        return;
      }
      setError(describeFailure(body, unknown).message);
    } catch {
      setError(network);
    }
    setBusy(false);
  }

  return (
    <div className="space-y-3">
      {error ? (
        <Banner tone="danger" role="alert">
          {error}
        </Banner>
      ) : null}
      <Button variant="secondary" busy={busy} onClick={() => void signOut()}>
        <Icon name="signOut" />
        {busy ? busyLabel : label}
      </Button>
    </div>
  );
}
