"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { browserApi } from "@/lib/api/browser";
import type { Locale } from "@/lib/api/locale";

/** What the seller sees beside the form: nothing yet, saving, saved, or not saved (it is tried again). */
export type AutosaveStatus = "idle" | "saving" | "saved" | "failed";

/** The steps whose typing is kept (the API's DraftProgress::STEPS). */
export type ProgressStep = "details" | "place";

/**
 * The saving rules, apart from React (K-2-09): a change is sent a moment after the last one; what
 * the server already has is not sent again; on leaving the page, what is waiting goes at once; a
 * failed send is tried again on the next change, or after a while. `send` resolves true once the
 * server has it.
 */
export function autosaver(
  send: (body: string, leaving: boolean) => Promise<boolean>,
  onStatus: (status: AutosaveStatus) => void,
  { delay = 1500, retry = 10_000 }: { delay?: number; retry?: number } = {},
) {
  let saved: string | null = null;
  let waiting: string | null = null;
  let timer: ReturnType<typeof setTimeout> | undefined;
  let stopped = false;

  const schedule = (ms: number) => {
    clearTimeout(timer);
    timer = setTimeout(() => void flush(false), ms);
  };

  async function flush(leaving: boolean) {
    if (waiting === null || stopped) return;
    const body = waiting;
    onStatus("saving");
    const ok = await send(body, leaving).catch(() => false);
    if (stopped) return;
    if (ok) {
      saved = body;
      if (waiting === body) waiting = null;
      onStatus(waiting === null ? "saved" : "saving");
    } else {
      onStatus("failed");
      if (!leaving) schedule(retry);
    }
  }

  return {
    /** What the form starts from: already on the server. */
    start(body: string) {
      saved = body;
    },
    change(body: string) {
      if (stopped) return;
      if (body === saved) {
        waiting = null;
        clearTimeout(timer);
        return;
      }
      waiting = body;
      schedule(delay);
    },
    leave: () => flush(true),
    /** The step is being saved for real: nothing more is sent from this form. */
    stop() {
      stopped = true;
      clearTimeout(timer);
    },
    /** That save failed (a field to fix): carry on saving the typing. */
    resume(body: string) {
      stopped = false;
      this.change(body);
    },
  };
}

/**
 * Saves a step's form as the seller types (PUT /posting/drafts/{id}/progress), and when the page is
 * left, so an unfinished ad survives a closed tab or a weak signal and can be finished on another
 * device. Call `stop()` before the step's own save (it clears the typing on the server), and
 * `resume()` if that save fails.
 */
export function useAutosave(locale: Locale, draftId: string, step: ProgressStep, data: Record<string, unknown>) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [status, setStatus] = useState<AutosaveStatus>("idle");
  const body = JSON.stringify(data);
  const saver = useRef<ReturnType<typeof autosaver> | null>(null);

  if (saver.current === null) {
    saver.current = autosaver(async (text, leaving) => {
      const { error } = await api.PUT("/posting/drafts/{id}/progress", {
        params: { path: { id: draftId } },
        body: { step, data: JSON.parse(text) as Record<string, unknown> },
        // Sent even as the page closes.
        keepalive: leaving,
      });
      return !error;
    }, setStatus);
    saver.current.start(body);
  }

  useEffect(() => {
    saver.current?.change(body);
  }, [body]);

  useEffect(() => {
    const leave = () => void saver.current?.leave();
    const hidden = () => {
      if (document.visibilityState === "hidden") leave();
    };
    addEventListener("pagehide", leave);
    document.addEventListener("visibilitychange", hidden);
    return () => {
      removeEventListener("pagehide", leave);
      document.removeEventListener("visibilitychange", hidden);
    };
  }, []);

  return { status, stop: () => saver.current?.stop(), resume: () => saver.current?.resume(body) };
}
