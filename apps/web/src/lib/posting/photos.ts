import { describeFailure } from "@/lib/api/errors";
import type { components } from "@/lib/api/schema";

export type Photo = components["schemas"]["PhotoResource"];
type Started = components["schemas"]["PhotoUploadResource"];

/** The longer side a photo is reduced to on the phone, and its JPEG quality (12 §2). */
export const MAX_EDGE = 2048;
export const QUALITY = 0.85;

/** What the API takes (POST /posting/drafts/{id}/photos); the phone sends JPEG after reducing. */
export const PHOTO_TYPES = ["image/jpeg", "image/png", "image/webp"] as const;
export type PhotoType = (typeof PHOTO_TYPES)[number];

export function isPhotoType(type: string): type is PhotoType {
  return (PHOTO_TYPES as readonly string[]).includes(type);
}

/** Tries of one photo before it is shown as failed; the seller can then try again. */
export const MAX_TRIES = 6;

/** Photos sent at the same time: two, so a weak signal is not split too thin. */
export const PARALLEL = 2;

/** The wait before try number `attempt + 1`, on a weak signal: 2 s, 5 s, 10 s, 20 s, then 30 s. */
export function retryDelay(attempt: number): number {
  const seconds = [2, 5, 10, 20, 30];
  return (seconds[Math.min(Math.max(attempt, 0), seconds.length - 1)] ?? 30) * 1000;
}

/** The size that fits within `edge` on the longer side, never larger than the photo. */
export function fitWithin(width: number, height: number, edge: number): { width: number; height: number } {
  const scale = Math.min(1, edge / Math.max(width, height, 1));
  return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
}

/** A copy of the list with the item at `from` moved to `to`. */
export function moveItem<T>(items: readonly T[], from: number, to: number): T[] {
  const copy = [...items];
  if (from < 0 || from >= copy.length) return copy;
  const [item] = copy.splice(from, 1);
  copy.splice(Math.max(0, Math.min(to, copy.length)), 0, item as T);
  return copy;
}

/**
 * The photos after the API answered a list: its order and states, and any photo this page knows
 * that the answer does not have yet (one that finished uploading while the list was on its way).
 */
export function mergePhotos(current: readonly Photo[], fresh: readonly Photo[]): Photo[] {
  const known = new Set(fresh.map((photo) => photo.id));
  return [...fresh, ...current.filter((photo) => !known.has(photo.id))];
}

/** How far a draft's photos are: ready ones, and whether there are enough to post. */
export function photoProgress(draft: { photos: readonly Photo[]; photo_rules: { min: number; max: number } }) {
  const ready = draft.photos.filter((photo) => photo.status === "ready").length;
  return { ready, min: draft.photo_rules.min, max: draft.photo_rules.max, enough: ready >= draft.photo_rules.min };
}

/** The photo shown first on the ad: the first ready one. */
export function coverOf(photos: readonly Photo[]): Photo | undefined {
  return photos.find((photo) => photo.status === "ready");
}

/**
 * Reduces a photo on the phone before upload (12 §2: 2048 px, JPEG). It saves the seller's data,
 * and the camera's metadata (GPS included) never leaves the phone: drawing on a canvas keeps
 * pixels only. The browser turns it the right way up. When the browser cannot read the file, it
 * is sent as it is, and the API decides.
 */
export async function reducePhoto(file: Blob): Promise<Blob> {
  if (typeof createImageBitmap !== "function" || typeof document === "undefined") return file;

  let bitmap: ImageBitmap;
  try {
    bitmap = await createImageBitmap(file, { imageOrientation: "from-image" });
  } catch {
    return file;
  }
  const size = fitWithin(bitmap.width, bitmap.height, MAX_EDGE);
  const canvas = document.createElement("canvas");
  canvas.width = size.width;
  canvas.height = size.height;
  const context = canvas.getContext("2d");
  if (!context) {
    bitmap.close();
    return file;
  }
  context.fillStyle = "#ffffff";
  context.fillRect(0, 0, size.width, size.height);
  context.drawImage(bitmap, 0, 0, size.width, size.height);
  bitmap.close();

  const reduced = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, "image/jpeg", QUALITY));
  return reduced ?? file;
}

/** One try at sending a photo: done, worth another try (weak signal, busy server), or failed for good. */
export type Attempt = { status: "done"; photo: Photo } | { status: "retry"; after?: number } | { status: "failed"; message: string };

type Answer<T> = { data?: T; error?: unknown; response: Response };

/** What sending a photo needs from the API client (browserApi), so tests can stand in for it. */
export type PhotoCalls = {
  start: (body: { content_type: PhotoType; bytes: number }) => Promise<Answer<{ data: Started }>>;
  uploaded: (photo: string) => Promise<Answer<{ data: Photo }>>;
  put: (url: string, init: RequestInit) => Promise<Response>;
};

/**
 * One try at the whole upload: ask for an upload URL, PUT the file to it (no cookies: the URL is
 * signed, and may be the storage's own), then confirm. A weak signal or a busy server is worth
 * another try; a refusal (not a photo, too large, the ad is full) is not, and its message, in
 * the page's language, comes from the API. A file the phone could not turn into a JPEG and that
 * is not a photo type the API takes is refused here (`notPhoto`).
 */
export async function sendPhoto(calls: PhotoCalls, file: Blob, text: { unknown: string; notPhoto: string }): Promise<Attempt> {
  if (!isPhotoType(file.type)) return { status: "failed", message: text.notPhoto };
  const unknown = text.unknown;
  try {
    const start = await calls.start({ content_type: file.type, bytes: file.size });
    if (!start.data) return refusal(start.response, start.error, unknown);
    const { photo, upload } = start.data.data;

    const put = await calls.put(upload.url, { method: upload.method, headers: upload.headers, body: file, credentials: "omit" });
    if (!put.ok) {
      // An expired or used URL: start again with a new one.
      if (put.status === 403 || put.status === 409) return { status: "retry" };
      return refusal(put, await put.json().catch(() => null), unknown);
    }

    const done = await calls.uploaded(photo.id);
    if (done.data) return { status: "done", photo: done.data.data };
    // The file did not arrive: send it again.
    if (done.response.status === 409) return { status: "retry" };
    return refusal(done.response, done.error, unknown);
  } catch {
    // No answer at all: the signal dropped.
    return { status: "retry" };
  }
}

function refusal(response: Response, body: unknown, unknown: string): Attempt {
  if (response.status >= 500) return { status: "retry" };
  if (response.status === 429) {
    const seconds = Number(response.headers.get("Retry-After"));
    return { status: "retry", after: Number.isFinite(seconds) && seconds > 0 ? seconds * 1000 : undefined };
  }
  return { status: "failed", message: describeFailure(body, unknown, ["content_type", "bytes"]).message };
}
