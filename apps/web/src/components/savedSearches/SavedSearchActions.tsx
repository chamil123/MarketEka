"use client";

import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Button } from "@/components/ui/Button";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";

export type SavedSearchActionsText = Pick<Dictionary["savedSearches"], "toggleOn" | "toggleOff" | "remove"> & { unknown: string };

/** A saved search's daily alert on or off, and removing it (K-4-12); the list is drawn again after. */
export function SavedSearchActions({ locale, id, alerts, t }: { locale: Locale; id: string; alerts: "daily" | "off"; t: SavedSearchActionsText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);

  async function run(call: () => Promise<{ error?: unknown; response: Response }>) {
    setBusy(true);
    try {
      const { error, response } = await call();
      if (response.ok) router.refresh();
      else toast(describeFailure(error, t.unknown).message);
    } catch {
      toast(t.unknown);
    }
    setBusy(false);
  }

  const options = { params: { path: { id } } };

  return (
    <div className="flex flex-wrap gap-2">
      <Button variant="secondary" busy={busy} onClick={() => void run(() => api.PATCH("/me/searches/{id}", { ...options, body: { alerts: alerts === "daily" ? "off" : "daily" } }))}>
        {alerts === "daily" ? t.toggleOff : t.toggleOn}
      </Button>
      <Button variant="secondary" busy={busy} onClick={() => void run(() => api.DELETE("/me/searches/{id}", options))}>
        {t.remove}
      </Button>
    </div>
  );
}
