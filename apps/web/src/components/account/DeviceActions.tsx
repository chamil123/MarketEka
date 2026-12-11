"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";

type Text = { end: string; ending: string; ended: string; endOthers: string; endedOthers: string; network: string; unknown: string };

/**
 * Signs one other device out (K-1-14). The list on the page is drawn on the server; after the
 * change it is drawn again (router.refresh).
 */
export function EndDeviceButton({ locale, id, t }: { locale: Locale; id: string; t: Text }) {
  const { run, busy, error } = useAction(locale, t, t.ended, (api) => api.DELETE("/me/sessions/{id}", { params: { path: { id } } }));

  return (
    <div className="space-y-2">
      <Button size="sm" variant="secondary" busy={busy} onClick={() => void run()}>
        {busy ? t.ending : t.end}
      </Button>
      {error ? (
        <Banner tone="danger" role="alert">
          {error}
        </Banner>
      ) : null}
    </div>
  );
}

/** "Sign out all other devices" (12 §1.3). */
export function EndOthersButton({ locale, t }: { locale: Locale; t: Text }) {
  const { run, busy, error } = useAction(locale, t, t.endedOthers, (api) => api.POST("/me/sessions/end-others"));

  return (
    <div className="space-y-2">
      <Button variant="secondary" busy={busy} onClick={() => void run()}>
        {busy ? t.ending : t.endOthers}
      </Button>
      {error ? (
        <Banner tone="danger" role="alert">
          {error}
        </Banner>
      ) : null}
    </div>
  );
}

function useAction(
  locale: Locale,
  t: Text,
  done: string,
  call: (api: ReturnType<typeof browserApi>) => Promise<{ error?: unknown; response: Response }>,
) {
  const router = useRouter();
  const toast = useToast();
  const [pending, startTransition] = useTransition();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function run() {
    setBusy(true);
    setError(null);
    try {
      const { error: body, response } = await call(browserApi(locale));
      if (response.ok) {
        toast(done, "success");
        startTransition(() => router.refresh());
      } else {
        setError(describeFailure(body, t.unknown).message);
      }
    } catch {
      setError(t.network);
    }
    setBusy(false);
  }

  return { run, busy: busy || pending, error };
}
