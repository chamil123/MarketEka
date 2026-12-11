"use client";

import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Button } from "@/components/ui/Button";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";

type Text = Pick<Dictionary["chat"], "block" | "unblock" | "blockConfirm" | "blockYes" | "cancel"> & { network: string; unknown: string };

/**
 * Blocks the other person of a conversation, or unblocks them (K-4-07). Blocking asks first, in
 * words that say what it does; unblocking does not, since it only gives back what was taken.
 * The API decides; the page then draws itself again from it.
 */
export function BlockButton({ locale, conversationId, name, blocked, t }: { locale: Locale; conversationId: string; name: string; blocked: boolean; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const [asking, setAsking] = useState(false);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  async function change(block: boolean) {
    setBusy(true);
    setProblem(null);
    try {
      const path = { params: { path: { id: conversationId } } };
      const { error, response } = block ? await api.POST("/conversations/{id}/block", path) : await api.DELETE("/conversations/{id}/block", path);
      if (response.ok) {
        setAsking(false);
        router.refresh();
      } else {
        setProblem(isApiError(error) ? error.error.message : t.unknown);
      }
    } catch {
      setProblem(t.network);
    }
    setBusy(false);
  }

  const failure = problem ? (
    <p role="alert" className="text-sm text-danger">
      {problem}
    </p>
  ) : null;

  if (blocked) {
    return (
      <span className="inline-flex flex-col gap-1">
        <Button type="button" variant="secondary" size="sm" busy={busy} onClick={() => void change(false)}>
          {t.unblock}
        </Button>
        {failure}
      </span>
    );
  }
  if (!asking) {
    return (
      <Button type="button" variant="secondary" size="sm" onClick={() => setAsking(true)}>
        {t.block}
      </Button>
    );
  }
  return (
    <div role="group" aria-label={t.block} className="w-full space-y-2">
      <p>{fill(t.blockConfirm, { name })}</p>
      <div className="flex flex-wrap gap-2">
        <Button type="button" variant="danger" busy={busy} onClick={() => void change(true)}>
          {t.blockYes}
        </Button>
        <Button type="button" variant="ghost" disabled={busy} onClick={() => setAsking(false)}>
          {t.cancel}
        </Button>
      </div>
      {failure}
    </div>
  );
}
