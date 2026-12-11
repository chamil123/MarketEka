import { useSyncExternalStore } from "react";
import type { browserApi } from "@/lib/api/browser";
import { describeFailure } from "@/lib/api/errors";

type Api = ReturnType<typeof browserApi>;

/**
 * The ads the member saved (K-4-11), for the hearts on the page: asked for once, in the browser
 * (GET /api/v1/me/favourites/ids), and shared by every heart, so a page of 24 cards costs one
 * request. The pages themselves are the same for everyone, so the edge may keep them (K-3-18).
 *
 * unknown: not known yet; guest: not signed in; member: the public ids of their saved ads.
 */
export type Saved = { status: "unknown" } | { status: "guest" } | { status: "member"; ids: ReadonlySet<string> };

const UNKNOWN: Saved = { status: "unknown" };
let current: Saved = UNKNOWN;
let loading: Promise<void> | null = null;
const listeners = new Set<() => void>();

export function savedNow(): Saved {
  return current;
}

function set(value: Saved): void {
  current = value;
  listeners.forEach((listener) => listener());
}

/** Asks once which ads are saved; again later if the API did not answer. */
export function loadSaved(api: Api): Promise<void> {
  loading ??= api
    .GET("/me/favourites/ids")
    .then(({ data, response }) => {
      if (data) set({ status: "member", ids: new Set(data.data) });
      else if (response.status === 401) set({ status: "guest" });
      else loading = null;
    })
    .catch(() => {
      loading = null;
    });
  return loading;
}

/** The outcome of a tap: done, not signed in, or refused with the API's words. */
export type SaveOutcome = { status: "ok" } | { status: "guest" } | { status: "failed"; message: string };

/**
 * Saves or removes an ad. The heart changes at once and goes back if the API refuses (the list
 * is full, the ad has left the site, no connection).
 */
export async function setSaved(api: Api, id: string, save: boolean, unknownError: string): Promise<SaveOutcome> {
  if (current.status !== "member") return { status: "guest" };
  const before = current;
  const ids = new Set(before.ids);
  if (save) ids.add(id);
  else ids.delete(id);
  set({ status: "member", ids });

  try {
    const options = { params: { path: { id } } };
    const { response, error } = save ? await api.PUT("/me/favourites/{id}", options) : await api.DELETE("/me/favourites/{id}", options);
    if (response.ok) return { status: "ok" };
    set(before);
    if (response.status === 401) {
      set({ status: "guest" });
      return { status: "guest" };
    }
    return { status: "failed", message: describeFailure(error, unknownError).message };
  } catch {
    set(before);
    return { status: "failed", message: unknownError };
  }
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

/** The saved ads, in a client component. Unknown on the server and until the first answer. */
export function useSaved(): Saved {
  return useSyncExternalStore(subscribe, savedNow, () => UNKNOWN);
}

/** For tests: forget what is known. */
export function resetSaved(value: Saved = UNKNOWN): void {
  loading = null;
  set(value);
}
