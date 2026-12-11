"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { ButtonLink } from "@/components/ui/Button";
import { Skeleton } from "@/components/ui/Feedback";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";
import { afterSignInPath, signInPath } from "@/lib/auth/redirect";

type Text = Dictionary["signIn"]["googleReturn"] & { network: string };

/**
 * Google's answer, handed to the API (POST /auth/google) with the `state` that ties it to this
 * browser (K-1-12). Signed in, it goes on to where the visitor was going, or to the terms first.
 * Once only: a second try with the same answer is refused by the API, so React's development
 * double run must not send it twice.
 */
export function GoogleReturn({ locale, t }: { locale: Locale; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [problem, setProblem] = useState<string | null>(null);
  const sent = useRef(false);

  useEffect(() => {
    if (sent.current) return;
    sent.current = true;

    const query = new URLSearchParams(window.location.search);
    const code = query.get("code");
    const state = query.get("state");
    // Leave the code out of the address bar and the history.
    window.history.replaceState(null, "", window.location.pathname);

    if (!code || !state) {
      // The person said no on Google's page, or came here without its answer.
      setProblem(query.get("error") ? t.cancelled : t.failed);
      return;
    }

    void (async () => {
      try {
        const { data, error } = await api.POST("/auth/google", { body: { code, state } });
        if (data) {
          window.location.assign(afterSignInPath(data.data.next, locale, data.data.pending_documents));
          return;
        }
        setProblem(describeFailure(error, t.failed).message);
      } catch {
        setProblem(t.network);
      }
    })();
  }, [api, locale, t]);

  if (problem) {
    return (
      <div className="space-y-4">
        <Banner tone="danger" role="alert">
          {problem}
        </Banner>
        <ButtonLink href={signInPath(locale)} block>
          {t.back}
        </ButtonLink>
      </div>
    );
  }

  return (
    <div className="space-y-3" role="status" aria-busy="true">
      <p>{t.working}</p>
      <Skeleton className="h-11 w-full" />
    </div>
  );
}
