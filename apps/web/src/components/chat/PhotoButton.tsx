"use client";

import { useRouter } from "next/navigation";
import { useMemo, useRef, useState } from "react";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { browserApi } from "@/lib/api/browser";
import { isApiError } from "@/lib/api/errors";
import { newKey } from "@/lib/chat/key";

type Text = Dictionary["chat"]["photo"] & { unknown: string };

/**
 * Sends one photo in a conversation (K-5-12, MSG-06), while the `chat_images` switch is on. The
 * file goes to the API as chosen; the API cleans it of location details, keeps it private to the
 * conversation, and says in the page's language when it refuses one (too large, not a photo, too
 * many in an hour, the other person has not written yet).
 *
 * The same key goes with a second try of the same file, so a photo whose answer was lost is
 * stored once.
 */
export function PhotoButton({ locale, conversationId, t }: { locale: Locale; conversationId: string; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);

  async function send(file: File) {
    setBusy(true);
    setProblem(null);
    setProblem(await sendPhoto(api, conversationId, file, newKey(), t));
    setBusy(false);
    if (input.current) input.current.value = "";
    router.refresh();
  }

  return (
    <div className="space-y-1">
      <label
        htmlFor="chat-photo"
        className="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-line bg-bg px-3 text-sm font-semibold text-fg transition-colors duration-150 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-primary hover:bg-surface"
      >
        <Icon name="camera" className="size-5" />
        {busy ? t.sending : t.add}
        <input
          ref={input}
          id="chat-photo"
          type="file"
          accept="image/jpeg,image/png,image/webp"
          className="sr-only"
          disabled={busy}
          aria-describedby="chat-photo-hint"
          onChange={(event) => {
            const file = event.target.files?.[0];
            if (file) void send(file);
          }}
        />
      </label>
      <p id="chat-photo-hint" className="text-xs text-muted">
        {t.hint}
      </p>
      {busy ? (
        <p role="status" className="sr-only">
          {t.sending}
        </p>
      ) : null}
      {problem ? (
        <p role="alert" className="text-sm text-danger">
          {problem}
        </p>
      ) : null}
    </div>
  );
}

/** How long one photo may take on a slow connection before the member is told to try again. */
const SEND_TIMEOUT_MS = 60_000;

/**
 * One try at sending a photo: null when the API has it, otherwise what to tell the member. The
 * API's own words when it refused; "not sent, try again" when the connection or the server failed.
 */
export async function sendPhoto(
  api: Pick<ReturnType<typeof browserApi>, "POST">,
  conversationId: string,
  file: Blob,
  key: string,
  t: Pick<Text, "failed" | "unknown">,
): Promise<string | null> {
  const body = new FormData();
  body.set("photo", file);
  body.set("client_key", key);

  try {
    // FormData goes as multipart: the browser sets the boundary.
    const { data, error, response } = await api.POST("/conversations/{id}/images", {
      params: { path: { id: conversationId } },
      body: body as never,
      signal: AbortSignal.timeout(SEND_TIMEOUT_MS),
    });
    if (data) return null;
    if (response.status >= 500 || response.status === 408 || response.status === 419) return t.failed;
    return isApiError(error) ? error.error.message : t.unknown;
  } catch {
    return t.failed;
  }
}
