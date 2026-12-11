/** Seconds left until a moment, never below zero: secondsUntil(resendAt, Date.now()). */
export function secondsUntil(at: number, now: number): number {
  return Math.max(0, Math.ceil((at - now) / 1000));
}

/** A wait as a clock shows it, the same in every language: 30 -> "0:30", 300 -> "5:00". */
export function formatCountdown(seconds: number): string {
  const whole = Math.max(0, Math.ceil(seconds));
  return `${Math.floor(whole / 60)}:${String(whole % 60).padStart(2, "0")}`;
}
