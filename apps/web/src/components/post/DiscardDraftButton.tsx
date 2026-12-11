"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import type { Locale } from "@/i18n/config";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";

/** Throws a draft away (DELETE /api/v1/posting/drafts/{id}) and goes back to step 1. */
export function DiscardDraftButton({ locale, id, t }: { locale: Locale; id: string; t: { draftDiscard: string; discarding: string; network: string; unknown: string } }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function discard() {
    setBusy(true);
    setError(null);
    try {
      const { error: body, response } = await browserApi(locale).DELETE("/posting/drafts/{id}", { params: { path: { id } } });
      if (response.ok || response.status === 404) {
        router.push(localePath(locale, "/post"));
        router.refresh();
        return;
      }
      setError(describeFailure(body, t.unknown).message);
    } catch {
      setError(t.network);
    }
    setBusy(false);
  }

  return (
    <div className="space-y-2">
      <Button variant="secondary" busy={busy} onClick={() => void discard()}>
        {busy ? t.discarding : t.draftDiscard}
      </Button>
      {error ? (
        <Banner tone="danger" role="alert">
          {error}
        </Banner>
      ) : null}
    </div>
  );
}
