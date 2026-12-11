"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Icon } from "@/components/ui/Icon";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";
import { signInPath } from "@/lib/auth/redirect";
import type { Address } from "@/lib/search/address";

export type SaveSearchText = Pick<Dictionary["savedSearches"], "save" | "saved" | "savedNote" | "title"> & { unknown: string };

/**
 * "♡ Save search" on a results page (K-4-12, 09 §5.2): saves the page, with its daily alert on.
 * The page is the same for everyone, so whether it was saved before is not shown: saving it again
 * gives back the one saved before. A guest signs in first and comes back to the page.
 */
export function SaveSearchButton({ locale, address, path, t }: { locale: Locale; address: Address; path: string; t: SaveSearchText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [saved, setSaved] = useState(false);

  async function save() {
    setBusy(true);
    try {
      const { data, error, response } = await api.POST("/me/searches", { body: { address, path } });
      if (data) {
        setSaved(true);
        toast(t.savedNote, "success");
      } else if (response.status === 401) {
        // Back to this search after signing in (its first page).
        router.push(signInPath(locale, localePath(locale, path)));
      } else {
        toast(describeFailure(error, t.unknown).message);
      }
    } catch {
      toast(t.unknown);
    }
    setBusy(false);
  }

  if (saved) {
    return (
      <Link href={localePath(locale, "/search/saved")} className="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-line px-3 text-sm font-semibold text-primary">
        <Icon name="heart" className="size-5 fill-current" />
        {t.saved}
      </Link>
    );
  }

  return (
    <button type="button" onClick={() => void save()} disabled={busy} className="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-line px-3 text-sm font-semibold disabled:opacity-60">
      <Icon name="heart" className="size-5" />
      {t.save}
    </button>
  );
}
