"use client";

import { useSyncExternalStore } from "react";
import { Badge } from "@/components/ui/Badge";
import type { Locale } from "@/i18n/config";
import { fill } from "@/i18n/fill";
import { formatClockTime } from "@/i18n/format";
import { openState, type Hours } from "@/lib/shop/hours";

function everyHalfMinute(callback: () => void): () => void {
  const timer = window.setInterval(callback, 30_000);
  return () => window.clearInterval(timer);
}

const thisMinute = () => Math.floor(Date.now() / 60_000);
const onTheServer = () => null;

/**
 * "Open now, until 17:30" or "Closed now", by Sri Lanka's clock (K-5-03). Drawn in the browser
 * only: the page is the same for everyone and kept for minutes, so the server cannot know the time.
 */
export function OpenNow({ hours, locale, t }: { hours: Hours; locale: Locale; t: { openNow: string; closedNow: string } }) {
  const minute = useSyncExternalStore(everyHalfMinute, thisMinute, onTheServer);
  if (minute === null) return null;

  const state = openState(hours, new Date(minute * 60_000));
  return <Badge icon="clock">{state.open ? fill(t.openNow, { time: formatClockTime(state.until, locale) }) : t.closedNow}</Badge>;
}
