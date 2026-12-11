/** The days of a shop's week, in the order the API gives them (K-5-03). */
export const DAYS = ["mon", "tue", "wed", "thu", "fri", "sat", "sun"] as const;

export type Day = (typeof DAYS)[number];

/** Each day "08:30" to "17:30" (closes may be "24:00"), or null when the shop is closed. */
export type Hours = Record<Day, { opens: string; closes: string } | null>;

const CLOCK = new Intl.DateTimeFormat("en-GB", { timeZone: "Asia/Colombo", weekday: "short", hour: "2-digit", minute: "2-digit", hourCycle: "h23" });

/** The day and the time ("HH:MM") in Sri Lanka at `now`: the shop's hours are in its own time. */
export function colomboClock(now: Date): { day: Day; time: string } {
  const parts = Object.fromEntries(CLOCK.formatToParts(now).map((part) => [part.type, part.value]));
  const day = (parts.weekday ?? "Mon").slice(0, 3).toLowerCase() as Day;

  return { day: DAYS.includes(day) ? day : "mon", time: `${parts.hour ?? "00"}:${parts.minute ?? "00"}` };
}

/** Whether the shop is open at `now`, and if so until when ("17:30"). */
export function openState(hours: Hours, now: Date): { open: true; until: string } | { open: false } {
  const { day, time } = colomboClock(now);
  const today = hours[day];

  return today !== null && today.opens <= time && time < today.closes ? { open: true, until: today.closes } : { open: false };
}
