"use client";

import { useRouter } from "next/navigation";
import { useEffect, useMemo, useReducer, useRef, useState, useSyncExternalStore } from "react";
import { Button } from "@/components/ui/Button";
import { cx } from "@/components/ui/cx";
import { TextAreaField } from "@/components/ui/Field";
import { OfferBox } from "./Offers";
import { PhotoButton } from "./PhotoButton";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { textLang } from "@/i18n/text";
import { browserApi } from "@/lib/api/browser";
import { newKey } from "@/lib/chat/key";
import { loadOutbox, nextToSend, type Outgoing, outbox, retryDelay, saveOutbox, sendOnce } from "@/lib/chat/outbox";

type Text = Dictionary["chat"] & { unknown: string };

/**
 * Writing in a conversation (K-4-01), made for a weak signal (K-4-02).
 *
 * A message leaves the box at once and waits below the conversation, "Sending…", until the API
 * has it; the page is then drawn again and shows it from the API (lib/chat/outbox.ts). Without a
 * connection it says so, and tries again on its own: sooner when the connection or the screen
 * comes back. The same key goes with every try, so the API stores it once. A refusal (a limit,
 * the other person no longer reachable) is shown on the message, in the page's language, with
 * "Edit" and "Remove": the member's words are never lost.
 *
 * `known`: the keys of the member's messages the page already shows, which no longer wait here.
 * `side`: the quick replies offered (K-5-12, MSG-05) are the buyer's questions or the seller's
 * answers. One tapped goes into the box, never straight to the other person, so it can be changed.
 * `photos`: whether a photo can be sent here (K-5-12, MSG-06): the switch is on and the other
 * person has written. `offers`: whether a price can be offered here (K-5-13): the switch is on and
 * the ad is on the site.
 */
export function Composer({ locale, conversationId, known, side, photos = false, offers = false, t }: { locale: Locale; conversationId: string; known: readonly string[]; side: "buying" | "selling"; photos?: boolean; offers?: boolean; t: Text }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const online = useOnline();
  const [body, setBody] = useState("");
  const [items, dispatch] = useReducer(outbox, []);
  const [ready, setReady] = useState(false);
  const busy = useRef(false);

  // What waited before the page was drawn anew (kept in the tab's session storage).
  useEffect(() => {
    dispatch({ type: "load", items: loadOutbox(window.sessionStorage, conversationId) });
    setReady(true);
  }, [conversationId]);

  useEffect(() => {
    if (ready) saveOutbox(window.sessionStorage, conversationId, items);
  }, [conversationId, items, ready]);

  // Shown by the conversation itself now: no longer waiting here.
  useEffect(() => dispatch({ type: "shown", keys: known }), [known]);

  // One at a time, in the order written.
  useEffect(() => {
    if (!ready || busy.current) return;
    const item = nextToSend(items);
    if (!item) return;
    busy.current = true;
    dispatch({ type: "sending", key: item.key });
    void sendOnce(api, conversationId, item, t.unknown).then((outcome) => {
      busy.current = false;
      dispatch({ type: "result", key: item.key, outcome });
      if (outcome.result === "sent") router.refresh();
    });
  }, [api, conversationId, items, ready, router, t.unknown]);

  // The next try after a failed one.
  const waitingTries = items.find((item) => item.state === "waiting")?.tries ?? 0;
  useEffect(() => {
    if (waitingTries === 0) return;
    const timer = window.setTimeout(() => dispatch({ type: "retry" }), retryDelay(waitingTries));
    return () => window.clearTimeout(timer);
  }, [waitingTries]);

  // At once when the connection comes back, or the phone wakes the page.
  useEffect(() => {
    const again = () => {
      if (document.visibilityState === "visible") dispatch({ type: "retry" });
    };
    window.addEventListener("online", again);
    document.addEventListener("visibilitychange", again);
    return () => {
      window.removeEventListener("online", again);
      document.removeEventListener("visibilitychange", again);
    };
  }, []);

  function send() {
    if (body.trim() === "") return;
    dispatch({ type: "write", key: newKey(), body });
    setBody("");
  }

  function quick(text: string) {
    setBody((now) => (now.trim() === "" ? text : `${now.trimEnd()} ${text}`));
    document.getElementById("chat-message")?.focus();
  }

  function edit(item: Outgoing) {
    dispatch({ type: "remove", key: item.key });
    setBody((now) => (now.trim() === "" ? item.body : `${now}\n${item.body}`));
  }

  return (
    <>
      {items.length > 0 ? <Outbox items={items} t={t} onRetry={() => dispatch({ type: "retry" })} onEdit={edit} onRemove={(item) => dispatch({ type: "remove", key: item.key })} /> : null}

      <form
        data-sticky-composer=""
        className="sticky bottom-[calc(3.5rem+1px+env(safe-area-inset-bottom))] space-y-2 border-t border-line bg-bg/95 pt-3 pb-2 lg:bottom-0"
        onSubmit={(event) => {
          event.preventDefault();
          send();
        }}
      >
        {online ? null : (
          <p role="status" className="text-sm text-warning">
            {t.offline}
          </p>
        )}
        <QuickReplies replies={Object.values(t.quick[side])} label={t.quick.label} hint={t.quick.hint} onPick={quick} />
        {/* No maxLength: it would cut a pasted message without a word. The API says when one is too long. */}
        <TextAreaField id="chat-message" label={t.messageLabel} value={body} onChange={(event) => setBody(event.target.value)} rows={2} />
        <Button type="submit" disabled={body.trim() === ""} block>
          {t.send}
        </Button>
      </form>
      {/* Outside the form: choosing a photo sends it, and never the words waiting in the box. */}
      {offers ? <OfferBox locale={locale} conversationId={conversationId} t={{ ...t.offer, unknown: t.unknown }} /> : null}
      {photos ? <PhotoButton locale={locale} conversationId={conversationId} t={{ ...t.photo, unknown: t.unknown }} /> : null}
    </>
  );
}

/**
 * Ready-made lines for the commonest questions and answers (K-5-12, MSG-05), in the page's
 * language: a row that scrolls sideways on a phone, so the box stays in view.
 */
export function QuickReplies({ replies, label, hint, onPick }: { replies: readonly string[]; label: string; hint: string; onPick: (text: string) => void }) {
  if (replies.length === 0) return null;

  return (
    <div role="group" aria-label={label} className="space-y-1">
      <p className="sr-only">{hint}</p>
      <ul className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
        {replies.map((reply) => (
          <li key={reply} className="shrink-0">
            <button type="button" onClick={() => onPick(reply)} className="inline-flex min-h-11 items-center rounded-full border border-line bg-bg px-3 text-sm text-fg transition-colors duration-150 hover:bg-surface">
              {reply}
            </button>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** The member's messages the API has not confirmed yet, below the conversation, each with where it is. */
export function Outbox({
  items,
  t,
  onRetry,
  onEdit,
  onRemove,
}: {
  items: readonly Outgoing[];
  t: Text;
  onRetry: () => void;
  onEdit: (item: Outgoing) => void;
  onRemove: (item: Outgoing) => void;
}) {
  return (
    <ol className="space-y-2" aria-label={t.pendingLabel}>
      {items.map((item) => (
        <li key={item.key} className="flex justify-end">
          <div className={cx("max-w-[85%] rounded-2xl rounded-br-sm px-3 py-2", item.state === "refused" ? "border border-danger bg-bg" : "bg-primary-soft")}>
            <span className="sr-only">{t.fromMe}</span>
            <p className="break-words whitespace-pre-wrap" lang={textLang(item.body)}>
              {item.body}
            </p>
            {item.state === "refused" ? (
              <div className="mt-1 space-y-1 text-sm">
                <p role="alert" className="text-danger">
                  {item.problem}
                </p>
                <p className="flex justify-end gap-2">
                  <Button variant="secondary" onClick={() => onEdit(item)}>
                    {t.edit}
                  </Button>
                  <Button variant="secondary" onClick={() => onRemove(item)}>
                    {t.remove}
                  </Button>
                </p>
              </div>
            ) : item.state === "waiting" ? (
              <div className="mt-1 flex flex-wrap items-center justify-end gap-2 text-xs text-warning">
                <span role="status">{t.notSent}</span>
                <Button variant="secondary" onClick={onRetry}>
                  {t.retryNow}
                </Button>
              </div>
            ) : (
              <p className="mt-1 text-right text-xs text-muted" role="status">
                {item.state === "sent" ? (
                  <>
                    <span aria-hidden="true">✓ </span>
                    {t.sent}
                  </>
                ) : (
                  t.sending
                )}
              </p>
            )}
          </div>
        </li>
      ))}
    </ol>
  );
}

function subscribeOnline(listener: () => void): () => void {
  window.addEventListener("online", listener);
  window.addEventListener("offline", listener);
  return () => {
    window.removeEventListener("online", listener);
    window.removeEventListener("offline", listener);
  };
}

/** Whether the browser has a connection; on the server, and until known, it has. */
function useOnline(): boolean {
  return useSyncExternalStore(
    subscribeOnline,
    () => navigator.onLine,
    () => true,
  );
}
