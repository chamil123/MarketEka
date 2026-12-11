"use client";

import { useEffect, useMemo, useState } from "react";
import { Banner } from "@/components/ui/Banner";
import { Button } from "@/components/ui/Button";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDateTime, formatFileSize } from "@/i18n/format";
import { browserApi } from "@/lib/api/browser";
import type { DataRequest } from "@/lib/api/dataRequests";
import { describeFailure } from "@/lib/api/errors";
import { Reverify, type ReverifyText } from "./Reverify";

export type DataCopiesText = Dictionary["account"]["data"]["copy"] & { verify: ReverifyText; network: string; unknown: string };

/** How often to look again while a copy is prepared, and for how long (it takes minutes). */
const LOOK_EVERY_MS = 5000;
const LOOKS = 60;

/** What one copy says: being prepared; ready, its size and until when; or no longer there. */
export function copyLine(request: DataRequest, locale: Locale, t: DataCopiesText): string {
  if (request.status === "open") return t.preparing;
  if (request.ready && request.bytes !== null && request.expires_at) {
    return fill(t.ready, { size: formatFileSize(request.bytes), date: formatDateTime(request.expires_at, locale) });
  }
  const until = request.expires_at ?? request.completed_at;
  return until ? fill(t.gone, { date: formatDateTime(until, locale) }) : t.preparing;
}

/**
 * A copy of the member's data (K-4-18; 12 §3): ask for one, see it prepared (the page looks again
 * every few seconds, and a notice says when it is ready), and download it for a few days. The
 * download needs a fresh code: when the API says so, "Confirm it is you" opens here and the
 * download goes on after it. One copy is prepared at a time.
 */
export function DataCopies({ locale, initial, t }: { locale: Locale; initial: DataRequest[]; t: DataCopiesText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [requests, setRequests] = useState(initial);
  const [busy, setBusy] = useState<string | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const [verifyFor, setVerifyFor] = useState<string | null>(null);
  const preparing = requests.some((request) => request.status === "open");

  useEffect(() => {
    if (!preparing) return;
    let looks = 0;
    const timer = window.setInterval(() => {
      looks += 1;
      if (looks > LOOKS) {
        window.clearInterval(timer);
        return;
      }
      api
        .GET("/me/data-requests")
        .then(({ data }) => {
          if (data) setRequests(data.data);
        })
        .catch(() => undefined);
    }, LOOK_EVERY_MS);
    return () => window.clearInterval(timer);
  }, [api, preparing]);

  async function ask() {
    setBusy("ask");
    setFailure(null);
    try {
      const { data, error } = await api.POST("/me/data-requests/export");
      if (data) setRequests((current) => [data.data, ...current]);
      else setFailure(describeFailure(error, t.unknown).message);
    } catch {
      setFailure(t.network);
    }
    setBusy(null);
  }

  async function download(id: string) {
    setBusy(id);
    setFailure(null);
    try {
      const { data, error, response } = await api.GET("/me/data-requests/{id}/download", { params: { path: { id } }, parseAs: "blob" });
      if (data) {
        save(data, fileName(response.headers.get("Content-Disposition")));
        setRequests((current) => current.map((request) => (request.id === id ? { ...request, downloaded_at: new Date().toISOString() } : request)));
      } else {
        const why = describeFailure(error, t.unknown);
        if (why.code === "reverification_required") setVerifyFor(id);
        else setFailure(why.message);
      }
    } catch {
      setFailure(t.network);
    }
    setBusy(null);
  }

  return (
    <div className="space-y-4">
      {failure ? (
        <Banner tone="danger" role="alert">
          {failure}
        </Banner>
      ) : null}
      {verifyFor ? (
        <Reverify
          locale={locale}
          t={t.verify}
          onVerified={() => {
            const id = verifyFor;
            setVerifyFor(null);
            void download(id);
          }}
          onCancel={() => setVerifyFor(null)}
        />
      ) : null}
      {requests.length === 0 ? (
        <p className="text-sm text-muted">{t.none}</p>
      ) : (
        <ul className="space-y-3" aria-live="polite">
          {requests.map((request) => (
            <li key={request.id} className="space-y-2 rounded-xl border border-line p-3">
              {request.requested_at ? <p className="text-sm text-muted">{fill(t.asked, { date: formatDateTime(request.requested_at, locale) })}</p> : null}
              <p>{copyLine(request, locale, t)}</p>
              {request.downloaded_at ? <p className="text-sm text-muted">{fill(t.downloaded, { date: formatDateTime(request.downloaded_at, locale) })}</p> : null}
              {request.ready ? (
                <Button variant="secondary" busy={busy === request.id} disabled={busy !== null || verifyFor !== null} onClick={() => void download(request.id)}>
                  {busy === request.id ? t.downloading : t.download}
                </Button>
              ) : null}
            </li>
          ))}
        </ul>
      )}
      <Button busy={busy === "ask"} disabled={preparing || busy !== null} onClick={() => void ask()}>
        {busy === "ask" ? t.asking : t.ask}
      </Button>
    </div>
  );
}

/** The API's file name when the browser may read it, else a plain one. */
export function fileName(disposition: string | null): string {
  const match = disposition?.match(/filename="?([^";]+)"?/);
  return match?.[1] ?? "marketeka-data.zip";
}

function save(file: Blob, name: string): void {
  const url = URL.createObjectURL(file);
  const link = document.createElement("a");
  link.href = url;
  link.download = name;
  document.body.append(link);
  link.click();
  link.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}
