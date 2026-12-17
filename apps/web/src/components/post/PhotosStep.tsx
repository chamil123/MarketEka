"use client";

import type { ReactNode } from "react";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { Badge } from "@/components/ui/Badge";
import { Banner } from "@/components/ui/Banner";
import { Button, ButtonLink, buttonClass } from "@/components/ui/Button";
import { cx } from "@/components/ui/cx";
import { Icon } from "@/components/ui/Icon";
import { useToast } from "@/components/ui/Toast";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { browserApi } from "@/lib/api/browser";
import type { Draft } from "@/lib/api/posting";
import {
  coverOf,
  MAX_TRIES,
  mergePhotos,
  moveItem,
  PARALLEL,
  type Photo,
  type PhotoCalls,
  photoProgress,
  reducePhoto,
  retryDelay,
  sendPhoto,
} from "@/lib/posting/photos";

type Text = Dictionary["post"]["photos"] & { network: string; unknown: string };

/** A photo on its way from the phone: reduced, then sent, with tries on a weak signal. */
type Upload = { key: string; file: Blob; preview: string | null; stage: "queued" | "preparing" | "sending" | "retrying" | "failed"; message: string | null };

/** Polls of a photo being checked (every 2 s) before saying it is taking longer. */
const POLLS = 45;

/**
 * Step 2 of posting (K-2-05, 09 §5.5): photos from the camera or the gallery, reduced on the
 * phone, uploaded two at a time with tries on a weak signal ("2 of 6 uploaded — continuing"), put
 * in order (the first ready one is the cover), and removed. The draft is saved as each photo
 * arrives, so leaving the page loses only the photos still on their way.
 */
export function PhotosStep({ locale, draft, t }: { locale: Locale; draft: Draft; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const toast = useToast();
  const [photos, setPhotos] = useState<Photo[]>(draft.photos);
  const [uploads, setUploads] = useState<Upload[]>([]);
  const [problem, setProblem] = useState<string | null>(null);
  const [slow, setSlow] = useState(false);
  const [sent, setSent] = useState(0);
  const started = useRef(new Set<string>());
  const previews = useRef(new Set<string>());
  const counter = useRef(0);
  const alive = useRef(true);
  const polls = useRef(0);

  const { min, max } = draft.photo_rules;
  const kept = photos.filter((photo) => photo.status !== "rejected");
  const free = max - kept.length - uploads.filter((upload) => upload.stage !== "failed").length;
  const busy = uploads.some((upload) => upload.stage !== "failed") || photos.some((photo) => photo.status === "uploaded");
  const progress = photoProgress({ photos, photo_rules: draft.photo_rules });
  const cover = coverOf(photos);

  const calls: PhotoCalls = useMemo(
    () => ({
      start: (body) => api.POST("/posting/drafts/{id}/photos", { params: { path: { id: draft.id } }, body }),
      uploaded: (photo) => api.POST("/posting/drafts/{id}/photos/{photo}/uploaded", { params: { path: { id: draft.id, photo } } }),
      put: (url, init) => fetch(url, init),
    }),
    [api, draft.id],
  );

  const update = useCallback((key: string, change: Partial<Upload>) => {
    setUploads((all) => all.map((upload) => (upload.key === key ? { ...upload, ...change } : upload)));
  }, []);

  const finish = useCallback((key: string) => {
    setUploads((all) => {
      const done = all.find((upload) => upload.key === key);
      if (done?.preview) {
        URL.revokeObjectURL(done.preview);
        previews.current.delete(done.preview);
      }
      return all.filter((upload) => upload.key !== key);
    });
  }, []);

  const run = useCallback(
    async (upload: Upload) => {
      update(upload.key, { stage: "preparing", message: null });
      const file = await reducePhoto(upload.file);

      for (let attempt = 0; alive.current; attempt++) {
        update(upload.key, { stage: "sending" });
        const result = await sendPhoto(calls, file, { unknown: t.unknown, notPhoto: t.notPhoto });
        if (!alive.current) return;
        if (result.status === "done") {
          finish(upload.key);
          setSent((count) => count + 1);
          setPhotos((all) => mergePhotos(all, [...all.filter((photo) => photo.id !== result.photo.id), result.photo]));
          return;
        }
        if (result.status === "failed" || attempt + 1 >= MAX_TRIES) {
          update(upload.key, { stage: "failed", message: result.status === "failed" ? result.message : t.failed });
          return;
        }
        update(upload.key, { stage: "retrying" });
        await waitForSignal(result.after ?? retryDelay(attempt));
      }
    },
    [calls, finish, t.failed, t.notPhoto, t.unknown, update],
  );

  // Starts queued photos, two at a time.
  useEffect(() => {
    const running = uploads.filter((upload) => upload.stage === "preparing" || upload.stage === "sending" || upload.stage === "retrying").length;
    const next = uploads.filter((upload) => upload.stage === "queued" && !started.current.has(upload.key)).slice(0, Math.max(0, PARALLEL - running));
    for (const upload of next) {
      started.current.add(upload.key);
      void run(upload);
    }
  }, [uploads, run]);

  // While a photo is being checked, asks for the photos again every 2 seconds.
  useEffect(() => {
    if (!photos.some((photo) => photo.status === "uploaded")) {
      polls.current = 0;
      return;
    }
    if (polls.current >= POLLS) {
      setSlow(true);
      return;
    }
    const timer = setTimeout(() => {
      polls.current += 1;
      api
        .GET("/posting/drafts/{id}/photos", { params: { path: { id: draft.id } } })
        .then(({ data }) => {
          if (data && alive.current) setPhotos((all) => mergePhotos(all, data.data));
        })
        // No answer: a new list (the same photos) arms the next poll.
        .catch(() => setPhotos((all) => [...all]));
    }, 2000);

    return () => clearTimeout(timer);
  }, [api, draft.id, photos]);

  // A batch finished: the next one counts from zero.
  const active = uploads.filter((upload) => upload.stage !== "failed").length;
  useEffect(() => {
    if (active === 0 && sent > 0) setSent(0);
  }, [active, sent]);

  useEffect(() => {
    alive.current = true;
    const urls = previews.current;
    return () => {
      alive.current = false;
      for (const url of urls) URL.revokeObjectURL(url);
    };
  }, []);

  function add(files: FileList | null) {
    if (!files || files.length === 0) return;
    const chosen = Array.from(files).slice(0, Math.max(0, free));
    if (chosen.length < files.length) toast(fill(t.tooMany, { count: chosen.length }));
    setProblem(null);
    setUploads((all) => [
      ...all,
      ...chosen.map((file) => {
        const preview = URL.createObjectURL(file);
        previews.current.add(preview);
        counter.current += 1;
        return { key: `upload-${counter.current}`, file, preview, stage: "queued" as const, message: null };
      }),
    ]);
  }

  function retry(key: string) {
    started.current.delete(key);
    update(key, { stage: "queued", message: null });
  }

  async function remove(photo: Photo) {
    const before = photos;
    setPhotos((all) => all.filter((p) => p.id !== photo.id));
    setProblem(null);
    try {
      const { response } = await api.DELETE("/posting/drafts/{id}/photos/{photo}", { params: { path: { id: draft.id, photo: photo.id } } });
      if (response.ok) {
        toast(t.removed, "success");
        return;
      }
      setProblem(t.unknown);
    } catch {
      setProblem(t.network);
    }
    setPhotos(before);
  }

  async function move(from: number, to: number) {
    const before = photos;
    const moved = moveItem(photos, from, to);
    setPhotos(moved);
    setProblem(null);
    try {
      const { data } = await api.PUT("/posting/drafts/{id}/photos/order", { params: { path: { id: draft.id } }, body: { photos: moved.map((photo) => photo.id) } });
      if (data) {
        setPhotos((all) => mergePhotos(all, data.data));
        return;
      }
      setProblem(t.unknown);
    } catch {
      setProblem(t.network);
    }
    setPhotos(before);
  }


  return (
    <div className="space-y-6">
      <div className="space-y-2">
        <p>{fill(t.intro, { max })}</p>
        <p className="text-sm text-muted">{min > 0 ? fill(t.need, { min }) : t.optional}</p>
        <p className="text-sm text-muted">{t.tip}</p>
        {/* The mark goes on by itself when the photo is processed (D27): the seller is told, not asked. */}
        <p className="text-sm text-muted">{t.watermark}</p>
      </div>

      {problem ? (
        <Banner tone="danger" role="alert">
          {problem}
        </Banner>
      ) : null}

      <div className="flex flex-col gap-2 sm:flex-row">
        <PickButton id="photo-camera" icon="camera" label={t.camera} disabled={free <= 0} capture onPick={add} />
        <PickButton id="photo-gallery" icon="image" label={t.gallery} disabled={free <= 0} multiple onPick={add} variant="secondary" />
      </div>
      {free <= 0 ? <p className="text-sm text-muted">{t.full}</p> : null}

      <p className="text-sm font-medium" role="status" aria-live="polite">
        {active > 0 ? `${fill(t.progress, { done: sent, total: sent + active })} — ${t.continuing}` : fill(t.count, { count: kept.length, max })}
      </p>
      {slow ? <Banner tone="caution">{t.slow}</Banner> : null}

      {photos.length > 0 || uploads.length > 0 ? (
        <ol className="grid grid-cols-2 gap-3 sm:grid-cols-3">
          {photos.map((photo, index) => (
            <li key={photo.id} className="space-y-2 rounded-xl border border-line bg-bg p-2">
              <Frame src={photo.thumb_url} alt={fill(t.alt, { n: index + 1 })}>
                {photo.status === "uploaded" ? <span className="text-sm text-muted">{t.checking}</span> : null}
                {photo.status === "rejected" ? (
                  <span className="text-sm text-danger" role="alert">
                    {photo.rejection}
                  </span>
                ) : null}
              </Frame>
              {cover?.id === photo.id ? <Badge icon="star">{t.cover}</Badge> : null}
              {/* Advice only (it looks dark, it looks blurred): the photo is kept either way. */}
              {photo.status === "ready" && photo.advice.length > 0 ? (
                <ul className="space-y-1 text-sm text-muted">
                  {photo.advice.map((line) => (
                    <li key={line}>{line}</li>
                  ))}
                </ul>
              ) : null}
              <div className="flex flex-wrap gap-1">
                {photo.status !== "rejected" ? (
                  <>
                    <IconButton icon="chevronLeft" label={t.earlier} disabled={index === 0} onClick={() => void move(index, index - 1)} />
                    <IconButton icon="chevronRight" label={t.later} disabled={index === photos.length - 1} onClick={() => void move(index, index + 1)} />
                    {photo.status === "ready" && cover?.id !== photo.id ? (
                      <Button variant="ghost" onClick={() => void move(index, 0)}>
                        {t.makeCover}
                      </Button>
                    ) : null}
                  </>
                ) : null}
                <IconButton icon="trash" label={t.remove} onClick={() => void remove(photo)} />
              </div>
            </li>
          ))}
          {uploads.map((upload) => (
            <li key={upload.key} className="space-y-2 rounded-xl border border-dashed border-line bg-bg p-2" aria-busy={upload.stage !== "failed"}>
              <Frame src={upload.preview} alt="" dim={upload.stage !== "failed"}>
                <span className={cx("text-sm", upload.stage === "failed" ? "text-danger" : "text-muted")} role={upload.stage === "failed" ? "alert" : undefined}>
                  {upload.stage === "failed" ? upload.message : upload.stage === "retrying" ? t.retrying : upload.stage === "sending" ? t.uploading : t.preparing}
                </span>
              </Frame>
              {upload.stage === "failed" ? (
                <div className="flex flex-wrap gap-1">
                  <Button variant="secondary" onClick={() => retry(upload.key)}>
                    {t.tryAgain}
                  </Button>
                  <IconButton icon="trash" label={t.remove} onClick={() => finish(upload.key)} />
                </div>
              ) : null}
            </li>
          ))}
        </ol>
      ) : null}

      <div className="flex flex-col gap-2">
        {busy ? <p className="text-sm text-muted">{t.wait}</p> : null}
        <ButtonLink
          href={localePath(locale, `/post/${draft.id}/details`)}
          size="lg"
          block
          aria-disabled={busy || !progress.enough}
          tabIndex={busy || !progress.enough ? -1 : undefined}
          onClick={(event) => {
            if (busy || !progress.enough) event.preventDefault();
          }}
        >
          {t.next}
        </ButtonLink>
        {!progress.enough && !busy ? (
          <ButtonLink href={localePath(locale, `/post/${draft.id}/details`)} variant="ghost">
            {t.skip}
          </ButtonLink>
        ) : null}
      </div>
    </div>
  );
}

/** The photo, or its preview while it uploads, with a line of status under it. */
function Frame({ src, alt, dim = false, children }: { src: string | null; alt: string; dim?: boolean; children?: ReactNode }) {
  return (
    <div className="space-y-1">
      <div className="aspect-[4/3] overflow-hidden rounded-lg bg-surface">
        {src ? (
          // A signed link to the API or the storage: not for Next.js's image optimiser.
          // eslint-disable-next-line @next/next/no-img-element
          <img src={src} alt={alt} loading="lazy" decoding="async" className={cx("size-full object-cover", dim && "opacity-60")} />
        ) : (
          <div className="flex size-full items-center justify-center text-muted">
            <Icon name="image" className="size-8" />
          </div>
        )}
      </div>
      {children}
    </div>
  );
}

/** A file input dressed as a button: the label is what is pressed, the input keeps it accessible. */
function PickButton({
  id,
  icon,
  label,
  disabled,
  capture = false,
  multiple = false,
  variant = "primary",
  onPick,
}: {
  id: string;
  icon: "camera" | "image";
  label: string;
  disabled: boolean;
  capture?: boolean;
  multiple?: boolean;
  variant?: "primary" | "secondary";
  onPick: (files: FileList | null) => void;
}) {
  return (
    <label htmlFor={id} aria-disabled={disabled} className={cx(buttonClass({ variant, size: "lg" }), "cursor-pointer focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-primary sm:flex-1")}>
      <input
        id={id}
        type="file"
        accept="image/*"
        className="sr-only"
        disabled={disabled}
        multiple={multiple}
        capture={capture ? "environment" : undefined}
        onChange={(event) => {
          onPick(event.target.files);
          event.target.value = "";
        }}
      />
      <Icon name={icon} />
      {label}
    </label>
  );
}

function IconButton({ icon, label, disabled = false, onClick }: { icon: "chevronLeft" | "chevronRight" | "trash"; label: string; disabled?: boolean; onClick: () => void }) {
  return (
    <button type="button" aria-label={label} title={label} disabled={disabled} onClick={onClick} className={cx(buttonClass({ variant: "secondary" }), "min-w-11 px-2")}>
      <Icon name={icon} />
    </button>
  );
}

/** Waits `ms`, and longer while the phone has no signal at all. */
function waitForSignal(ms: number): Promise<void> {
  return new Promise((resolve) => {
    setTimeout(() => {
      if (typeof navigator === "undefined" || navigator.onLine) resolve();
      else window.addEventListener("online", () => resolve(), { once: true });
    }, ms);
  });
}
