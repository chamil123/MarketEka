import type { ReactNode } from "react";
import { cx } from "./cx";
import { Icon, type IconName } from "./Icon";

/**
 * A message across the content: the site notice, a form's error, a safety warning where the risk
 * is (09 §1). For a message that appears after an action, pass role="alert" (errors) or
 * role="status" (confirmations), so screen readers announce it.
 */
export type BannerTone = "info" | "success" | "caution" | "danger";

const TONES: Record<BannerTone, { className: string; icon: IconName }> = {
  info: { className: "border-primary/30 bg-primary-soft", icon: "info" },
  success: { className: "border-success/30 bg-success-soft", icon: "check" },
  caution: { className: "border-warning/30 bg-warning-soft", icon: "alert" },
  danger: { className: "border-danger/30 bg-danger-soft", icon: "alert" },
};

const ICON_COLOURS: Record<BannerTone, string> = {
  info: "text-primary",
  success: "text-success",
  caution: "text-warning",
  danger: "text-danger",
};

export function Banner({
  tone = "info",
  title,
  children,
  action,
  role,
  className,
}: {
  tone?: BannerTone;
  title?: ReactNode;
  children: ReactNode;
  action?: ReactNode;
  role?: "alert" | "status";
  className?: string;
}) {
  const look = TONES[tone];

  return (
    <div role={role} className={cx("flex items-start gap-3 rounded-xl border px-4 py-3", look.className, className)}>
      <span className={cx("mt-0.5", ICON_COLOURS[tone])}>
        <Icon name={look.icon} />
      </span>
      <div className="min-w-0 flex-1 space-y-1">
        {title ? <p className="font-semibold">{title}</p> : null}
        <div>{children}</div>
        {action ? <div className="pt-1">{action}</div> : null}
      </div>
    </div>
  );
}
