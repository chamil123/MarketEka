"use client";

import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button, ButtonLink } from "@/components/ui/Button";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import type { MyListing } from "@/lib/api/posting";

type Text = Dictionary["account"]["myAds"] & { network: string; unknown: string };
type Move = "pause" | "resume" | "sold" | "renew";

const DONE: Record<Move, "paused" | "resumed" | "markedSold" | "renewed"> = { pause: "paused", resume: "resumed", sold: "markedSold", renew: "renewed" };

/**
 * What a seller may do with one of their ads now (K-2-14, FR-L5), as the API says: change it (or
 * fix and send a returned one again), pause it and put it back, mark it sold, renew it free once it
 * ended, mark it reserved for a buyer and available again (K-5-07), and delete it after a second
 * tap. While boosts are sold, a live ad links to its boost page (K-6-07).
 */
export function MyAdActions({
  locale,
  listing,
  t,
  compact = false,
  boost,
}: {
  locale: Locale;
  listing: Pick<MyListing, "id" | "status" | "actions" | "editing"> & { held?: boolean; reserved?: boolean };
  t: Text;
  compact?: boolean;
  /** The words of the link to boost a live ad (K-6-07), while boosts are sold; none: no link. */
  boost?: string;
}) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const { actions } = listing;
  const path = { params: { path: { id: listing.id } } };

  async function run(task: () => Promise<{ error?: unknown; response: Response }>, done: string | null, after?: () => void) {
    setBusy(true);
    setProblem(null);
    try {
      const { error, response } = await task();
      if (response.ok) {
        if (done) toast(done, "success");
        if (after) after();
        else router.refresh();
        setBusy(false);
        return;
      }
      setProblem(isApiError(error) ? error.error.message : t.unknown);
    } catch {
      setProblem(t.network);
    }
    setBusy(false);
  }

  const move = (name: Move) =>
    run(() => api.POST(`/me/listings/{id}/${name}`, path), t[DONE[name]]);

  const reserve = (on: boolean) =>
    run(() => api.POST("/me/listings/{id}/reserved", { ...path, body: { reserved: on } }), on ? t.reservedDone : t.availableDone);

  async function edit() {
    setBusy(true);
    setProblem(null);
    try {
      const { data, error } = await api.POST("/me/listings/{id}/edit", path);
      if (data) {
        router.push(localePath(locale, `/post/${data.data.id}/check`));
        return;
      }
      setProblem(isApiError(error) ? error.error.message : t.unknown);
    } catch {
      setProblem(t.network);
    }
    setBusy(false);
  }

  const size = compact ? "sm" : "md";

  return (
    <div className="space-y-2">
      {problem ? (
        <Banner tone="danger" role="alert">
          {problem}
        </Banner>
      ) : null}
      {confirming ? (
        <div className="space-y-2 rounded-xl border border-danger p-3" role="group" aria-label={t.delete}>
          <p className="text-sm">{t.deleteConfirm}</p>
          <div className="flex flex-wrap gap-2">
            <Button variant="danger" size={size} busy={busy} onClick={() => void run(() => api.DELETE("/me/listings/{id}", path), t.deleted, () => router.push(localePath(locale, "/account/ads")))}>
              {t.deleteYes}
            </Button>
            <Button variant="ghost" size={size} disabled={busy} onClick={() => setConfirming(false)}>
              {t.cancel}
            </Button>
          </div>
        </div>
      ) : (
        <div className="flex flex-wrap gap-2">
          {listing.editing ? (
            <ButtonLink href={localePath(locale, `/post/${listing.editing}/check`)} size={size}>
              {t.continueEdit}
            </ButtonLink>
          ) : actions.edit ? (
            <Button size={size} busy={busy} onClick={() => void edit()}>
              {listing.status === "returned" ? t.fix : t.edit}
            </Button>
          ) : null}
          {actions.renew ? (
            <Button size={size} busy={busy} onClick={() => void move("renew")}>
              {t.renew}
            </Button>
          ) : null}
          {boost && listing.status === "live" && !listing.held ? (
            <ButtonLink href={localePath(locale, `/account/ads/${listing.id}/boost`)} variant="secondary" size={size}>
              {boost}
            </ButtonLink>
          ) : null}
          {actions.resume ? (
            <Button variant="secondary" size={size} busy={busy} onClick={() => void move("resume")}>
              {t.resume}
            </Button>
          ) : null}
          {actions.pause ? (
            <Button variant="secondary" size={size} busy={busy} onClick={() => void move("pause")}>
              {t.pause}
            </Button>
          ) : null}
          {actions.sold ? (
            <Button variant="secondary" size={size} busy={busy} onClick={() => void move("sold")}>
              {t.sold}
            </Button>
          ) : null}
          {actions.reserve ? (
            <Button variant="secondary" size={size} busy={busy} onClick={() => void reserve(!listing.reserved)}>
              {listing.reserved ? t.unreserve : t.reserve}
            </Button>
          ) : null}
          {actions.delete ? (
            <Button variant="ghost" size={size} disabled={busy} onClick={() => setConfirming(true)}>
              {t.delete}
            </Button>
          ) : null}
        </div>
      )}
    </div>
  );
}
