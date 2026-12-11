import type { MyAppeal } from "@/lib/api/posting";

/** An appeal is a few sentences: long enough to say what was missed, short enough to read (the API checks the same). */
export const APPEAL_MIN = 20;
export const APPEAL_MAX = 1000;

/**
 * What the status page says about appealing (K-2-19), from the API's answer:
 *   form     the last decision can be appealed: offer it, until a date
 *   sent     an appeal was sent: show where it is (open, upheld, overturned, withdrawn)
 *   closed   a decision stands that cannot be appealed now: say why (the days are over, or the rule)
 *   nothing  there is no return or removal to speak of
 */
export type AppealView =
  | { kind: "form"; until: string }
  | { kind: "sent"; appeal: NonNullable<MyAppeal["appeal"]> }
  | { kind: "closed"; because: "expired" | "rule" }
  | { kind: "nothing" };

export function appealView(appeal: MyAppeal | null): AppealView {
  if (appeal === null) return { kind: "nothing" };
  if (appeal.appeal) return { kind: "sent", appeal: appeal.appeal };
  if (appeal.can_appeal && appeal.until) return { kind: "form", until: appeal.until };
  if (appeal.closed_because === "expired" || appeal.closed_because === "rule") return { kind: "closed", because: appeal.closed_because };
  return { kind: "nothing" };
}

/** Whether an appeal's text may be sent: its length in characters as a person counts them. */
export function appealTextFits(text: string): boolean {
  const length = [...new Intl.Segmenter(undefined, { granularity: "grapheme" }).segment(text.trim())].length;
  return length >= APPEAL_MIN && length <= APPEAL_MAX;
}
