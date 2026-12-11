"use client";

import { useRouter } from "next/navigation";
import type { ChannelAuthorizationHandler, Options } from "pusher-js";
import { useEffect, useMemo, useState } from "react";
import type { Locale } from "@/i18n/config";
import { browserApi } from "@/lib/api/browser";
import type { ChatLive } from "@/lib/api/chat";
import { refreshBadges } from "@/lib/member/badges";

/**
 * Keeps a chat page current (K-4-01 part 2). Draws nothing.
 *
 * With live delivery (`live`, from GET /me/chat/live), it opens a WebSocket to Reverb, joins the
 * member's private channel through the API (POST /broadcasting/auth, with the session), and on
 * each "conversation changed" draws the page again and updates the navigation's counts. On the
 * page of one conversation (`conversationId`), only that conversation's changes redraw it.
 * The socket says only what changed: the page asks the API for the rest, as on a refresh.
 *
 * The WebSocket library (pusher-js, which speaks Reverb's protocol) loads only here, after the
 * page is shown. It talks to our own server only: no statistics, and no fallback through other
 * transports. Until the socket is connected, and whenever it drops, the page asks again every
 * `every` milliseconds while it is on the screen; after a drop, it catches up once on
 * reconnecting. Without live delivery, it only asks on that timer.
 *
 * On a weak signal (K-4-02) a phone that sleeps, or loses its connection, may miss what was said
 * meanwhile, socket or not: the page also catches up when it comes back on the screen and when the
 * connection comes back. The inbox shows no marks, so it ignores "delivered".
 */
export function LiveChat({ locale, live, every, conversationId }: { locale: Locale; live: ChatLive; every: number; conversationId?: string }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const router = useRouter();
  const [connected, setConnected] = useState(false);
  // The page is drawn again on every change, and `live` comes with it as a new object: the socket
  // depends on what it says, not on the object, or every change would open a new socket.
  const where = live ? JSON.stringify(live) : null;

  useEffect(() => {
    if (!where) return;
    const details = JSON.parse(where) as NonNullable<ChatLive>;
    let stopped = false;
    let disconnect = () => {};

    void import("pusher-js")
      .then(({ default: Pusher }) => {
        if (stopped) return;
        const pusher = new Pusher(details.key, socketOptions(details, joinThrough(api)));
        disconnect = () => pusher.disconnect();

        const watch = dropWatcher();
        pusher.connection.bind("state_change", ({ current }: { current: string }) => {
          const { connected: now, catchUp } = watch(current);
          setConnected(now);
          if (catchUp) {
            // Back after a drop: what changed meanwhile was not heard.
            router.refresh();
            void refreshBadges(api);
          }
        });
        pusher.subscribe(`private-${details.channel}`).bind("conversation.changed", (event: { conversation?: string; what?: string }) => {
          if (redraws(event, conversationId)) router.refresh();
          // The counts change with a message or a read anywhere; never with "delivered".
          if (event.what !== "delivered") void refreshBadges(api);
        });
      })
      .catch(() => undefined);

    return () => {
      stopped = true;
      disconnect();
    };
  }, [api, where, router, conversationId]);

  useEffect(() => {
    let hiddenSince: number | null = null;
    const catchUp = () => {
      router.refresh();
      void refreshBadges(api);
    };
    const onVisibility = () => {
      if (document.visibilityState === "hidden") {
        hiddenSince = Date.now();
      } else if (hiddenSince !== null && Date.now() - hiddenSince > CATCH_UP_AFTER_MS) {
        hiddenSince = null;
        catchUp();
      }
    };
    window.addEventListener("online", catchUp);
    document.addEventListener("visibilitychange", onVisibility);
    return () => {
      window.removeEventListener("online", catchUp);
      document.removeEventListener("visibilitychange", onVisibility);
    };
  }, [api, router]);

  return connected ? null : <RefreshWhileOpen every={every} />;
}

/**
 * Follows the socket's states (pusher-js: connecting, connected, unavailable…) and says when the
 * page must catch up: on connecting again after a drop. Not on the first connection: the page was
 * drawn just before it.
 */
export function dropWatcher(): (state: string) => { connected: boolean; catchUp: boolean } {
  let wasConnected = false;
  let dropped = false;
  return (state) => {
    if (state !== "connected") {
      dropped = wasConnected;
      return { connected: false, catchUp: false };
    }
    const catchUp = dropped;
    wasConnected = true;
    dropped = false;
    return { connected: true, catchUp };
  };
}

/** A page that was away longer than this asks again when it is back on the screen. */
const CATCH_UP_AFTER_MS = 5_000;

/**
 * Whether a change heard on the member's channel changes this page: on a conversation's page,
 * any change of that conversation; on the inbox, a new message or a read, never "delivered".
 */
export function redraws(event: { conversation?: string; what?: string }, conversationId?: string): boolean {
  return conversationId ? event.conversation === conversationId : event.what !== "delivered";
}

/**
 * The WebSocket's options: our Reverb server only, over wss (ws for local development), with no
 * statistics and no other transport, so nothing goes to Pusher's own servers.
 */
export function socketOptions(live: NonNullable<ChatLive>, join: ChannelAuthorizationHandler): Options {
  const secure = live.scheme === "https";
  return {
    cluster: "",
    wsHost: live.host,
    wsPort: live.port,
    wssPort: live.port,
    forceTLS: secure,
    enabledTransports: secure ? ["wss"] : ["ws"],
    disableStats: true,
    channelAuthorization: { customHandler: join },
  };
}

/** Joining the private channel through the API, with the member's session and CSRF token. */
export function joinThrough(api: Pick<ReturnType<typeof browserApi>, "POST">): ChannelAuthorizationHandler {
  return ({ socketId, channelName }, callback) => {
    api
      .POST("/broadcasting/auth", { body: { socket_id: socketId, channel_name: channelName } })
      .then(({ data }) => (data ? callback(null, { auth: data.auth }) : callback(new Error("refused"), null)))
      .catch((error: unknown) => callback(error instanceof Error ? error : new Error("network"), null));
  };
}

/**
 * Draws the page again every `every` milliseconds while it is on the screen, so new messages and
 * conversations appear without live delivery (K-4-01). Draws nothing.
 */
export function RefreshWhileOpen({ every }: { every: number }) {
  const router = useRouter();

  useEffect(() => {
    const timer = window.setInterval(() => {
      if (document.visibilityState === "visible") router.refresh();
    }, every);
    return () => window.clearInterval(timer);
  }, [router, every]);

  return null;
}

/**
 * Marks a conversation read once its newest unseen message is on the screen, and again when a
 * newer one arrives (`latest` changes): the other side then sees "Seen", and the navigation's
 * count goes down. Draws nothing.
 */
export function MarkConversationRead({ locale, conversationId, latest }: { locale: Locale; conversationId: string; latest: string | null }) {
  const api = useMemo(() => browserApi(locale), [locale]);

  useEffect(() => {
    if (!latest) return;
    api
      .POST("/conversations/{id}/read", { params: { path: { id: conversationId } } })
      .then(() => refreshBadges(api))
      .catch(() => undefined);
  }, [api, conversationId, latest]);

  return null;
}
