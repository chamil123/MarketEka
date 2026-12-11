"use client";

import { usePathname, useRouter } from "next/navigation";
import { useEffect, useMemo } from "react";
import { cx } from "@/components/ui/cx";
import { Icon } from "@/components/ui/Icon";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import { browserApi } from "@/lib/api/browser";
import { signInPath } from "@/lib/auth/redirect";
import { loadSaved, setSaved, useSaved } from "@/lib/member/favourites";

/** The heart's words, picked on the server: the whole dictionary is not sent. */
export type FavouriteText = { save: string; saveShort: string; saved: string; savedToast: string; removedToast: string; unknown: string };

/**
 * The heart that saves an ad (K-4-11, BUY-01; 09 §5.3, §5.4): a toggle button, pressed when the ad
 * is saved. A guest is sent to sign in and comes back to the page. On a card it sits on the photo,
 * above the card's link; on the ad page it says "Save" or "Saved" in words too. `refresh`: the
 * page lists saved ads, and is drawn again after a change.
 */
export function FavouriteButton({ id, locale, t, variant = "card", refresh = false }: { id: string; locale: Locale; t: FavouriteText; variant?: "card" | "page"; refresh?: boolean }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const saved = useSaved();
  const router = useRouter();
  const pathname = usePathname();
  const toast = useToast();
  const pressed = saved.status === "member" && saved.ids.has(id);

  useEffect(() => {
    void loadSaved(api);
  }, [api]);

  async function toggle() {
    if (saved.status === "unknown") await loadSaved(api);
    const outcome = await setSaved(api, id, !pressed, t.unknown);
    if (outcome.status === "guest") {
      router.push(signInPath(locale, pathname));
      return;
    }
    // The list being full is rare and asks for nothing urgent: said in a toast, as the confirmations are.
    toast(outcome.status === "ok" ? (pressed ? t.removedToast : t.savedToast) : outcome.message);
    if (outcome.status === "ok" && refresh) router.refresh();
  }

  return (
    <button
      type="button"
      aria-pressed={pressed}
      aria-label={variant === "card" ? t.save : undefined}
      onClick={() => void toggle()}
      className={cx(
        "inline-flex items-center justify-center gap-1.5 text-sm font-semibold",
        variant === "card" ? "relative z-10 size-11 rounded-full" : "min-h-11 rounded-xl border border-line px-3",
        pressed ? "text-danger" : "text-fg",
      )}
    >
      <span className={cx(variant === "card" && "flex size-8 items-center justify-center rounded-full bg-bg/90 shadow-sm")}>
        <Icon name="heart" className={cx("size-5", pressed && "fill-current")} />
      </span>
      {variant === "page" ? <span>{pressed ? t.saved : t.saveShort}</span> : null}
    </button>
  );
}
