"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { track } from "@/lib/analytics/events";
import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";

type Text = Dictionary["post"]["check"] & { network: string; unknown: string };

/** The step whose page fixes what the API named: a field of the details, the photos, the place. */
export function stepToFix(fields: readonly string[]): "/details" | "/photos" | "/place" | null {
  if (fields.some((field) => field === "details" || field.startsWith("details."))) return "/details";
  if (fields.includes("photos")) return "/photos";
  if (fields.some((field) => field === "place" || field.startsWith("place.") || field.startsWith("contact."))) return "/place";
  return null;
}

/**
 * Posts the draft (K-2-08): POST /posting/drafts/{id}/submit, then the ad's status page. A
 * refusal (it repeats another ad, a photo is still being checked, a value no longer fits) is
 * shown with the API's words, and a link to the step that fixes it.
 */
export function SubmitDraftButton({ locale, draftId, category, change = false, t }: { locale: Locale; draftId: string; category?: string; change?: boolean; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<{ message: string; fix: string | null } | null>(null);

  async function post() {
    setBusy(true);
    setProblem(null);
    try {
      const { data, error } = await api.POST("/posting/drafts/{id}/submit", { params: { path: { id: draftId } } });
      if (data) {
        // Counted for product analytics (K-4-25): a posting that was finished.
        track("posting.submitted", category ? { category } : {});
        router.push(localePath(locale, `/account/ads/${data.data.id}`));
        return;
      }
      if (isApiError(error)) {
        const fields = error.error.fields ?? {};
        const first = Object.values(fields)[0]?.[0];
        const fix = stepToFix(Object.keys(fields));
        setProblem({ message: error.error.code === "validation_failed" && first ? first : error.error.message, fix: fix ? localePath(locale, `/post/${draftId}${fix}`) : null });
      } else {
        setProblem({ message: t.unknown, fix: null });
      }
    } catch {
      setProblem({ message: t.network, fix: null });
    }
    setBusy(false);
  }

  return (
    <div className="space-y-3">
      {problem ? (
        <Banner
          tone="danger"
          role="alert"
          action={
            problem.fix ? (
              <Link href={problem.fix} className="font-semibold text-primary underline">
                {t.fix}
              </Link>
            ) : undefined
          }
        >
          {problem.message}
        </Banner>
      ) : null}
      <Button size="lg" block busy={busy} onClick={() => void post()}>
        {change ? (busy ? t.saving : t.save) : busy ? t.posting : t.post}
      </Button>
    </div>
  );
}
