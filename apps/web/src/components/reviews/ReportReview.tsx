"use client";

import { useMemo, useState } from "react";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { browserApi } from "@/lib/api/browser";

type Text = Pick<Dictionary["reviews"], "report" | "reported" | "reportSignIn"> & { network: string };

/**
 * "Report this review" (K-5-09): sends it to Marketeka staff. The API answers the same whatever
 * happens next, so the member is only thanked; a guest is asked to sign in.
 */
export function ReportReview({ locale, id, t }: { locale: Locale; id: string; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [state, setState] = useState<"idle" | "busy" | "done" | "guest" | "failed">("idle");

  async function report() {
    setState("busy");
    try {
      const { response } = await api.POST("/reviews/{id}/report", { params: { path: { id } } });
      setState(response.status === 401 ? "guest" : response.ok ? "done" : "failed");
    } catch {
      setState("failed");
    }
  }

  if (state === "done" || state === "guest" || state === "failed") {
    return (
      <p role="status" className="text-sm text-muted">
        {state === "done" ? t.reported : state === "guest" ? t.reportSignIn : t.network}
      </p>
    );
  }

  return (
    <button
      type="button"
      onClick={() => void report()}
      disabled={state === "busy"}
      className="inline-flex min-h-11 items-center gap-2 text-sm text-muted underline disabled:opacity-60"
    >
      <Icon name="flag" className="size-4" />
      {t.report}
    </button>
  );
}
