import type { ReactNode } from "react";
import { cx } from "./cx";
import { Icon, type IconName } from "./Icon";

/**
 * Short labels on cards and pages (09 §2):
 * - verified: a checked fact ("Phone verified"), never praise ("Trusted seller", 09 §1).
 * - caution, danger: warnings and removals.
 * - paid: paid placements only ("Top ad", "Urgent"), so they are recognisable at a glance (BR8).
 * - neutral: anything else.
 * Every tone except neutral carries its icon as well as its colour: never colour alone.
 */
export type BadgeTone = "neutral" | "verified" | "caution" | "danger" | "paid";

const TONES: Record<BadgeTone, { className: string; icon: IconName | null }> = {
  neutral: { className: "bg-surface text-fg", icon: null },
  verified: { className: "bg-success-soft text-success", icon: "check" },
  caution: { className: "bg-warning-soft text-warning", icon: "alert" },
  danger: { className: "bg-danger-soft text-danger", icon: "ban" },
  paid: { className: "bg-paid text-on-paid", icon: "star" },
};

export function Badge({ tone = "neutral", icon, children }: { tone?: BadgeTone; icon?: IconName; children: ReactNode }) {
  const look = TONES[tone];
  const shown = icon ?? look.icon;

  // Never wider than its card: the words wrap, and a word longer than the card is broken as a last
  // resort ("சரிபார்க்கப்பட்டது" is about 130 px, wider than a card's text on a 360 px phone).
  return (
    <span className={cx("inline-flex max-w-full items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold", look.className)}>
      {shown ? <Icon name={shown} className="size-3.5 shrink-0" /> : null}
      <span className="min-w-0 [overflow-wrap:anywhere]">{children}</span>
    </span>
  );
}
