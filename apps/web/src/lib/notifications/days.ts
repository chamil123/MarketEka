import type { Notice } from "@/lib/api/notifications";

/** The day a notice belongs to, in Sri Lanka's time: the centre groups by it (09 §5.7). */
export function dayOf(iso: string, timeZone = "Asia/Colombo"): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone, year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date(iso));
}

/** Notices grouped by day, keeping their order (the newest first). */
export function byDay(notices: Notice[], timeZone = "Asia/Colombo"): { day: string; notices: Notice[] }[] {
  const groups: { day: string; notices: Notice[] }[] = [];
  for (const notice of notices) {
    const day = dayOf(notice.created_at, timeZone);
    const last = groups[groups.length - 1];
    if (last && last.day === day) last.notices.push(notice);
    else groups.push({ day, notices: [notice] });
  }
  return groups;
}

/** The bell's words: "Notifications", or "Notifications, 3 unread". */
export function bellLabel(count: number | null, t: { label: string; unread: string }): string {
  return count && count > 0 ? t.unread.replace("{count}", String(count)) : t.label;
}
