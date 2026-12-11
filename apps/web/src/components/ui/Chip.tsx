import type { ComponentProps } from "react";
import { cx } from "./cx";

/**
 * A small toggle: a filter value, a location ("Colombo ▾"). `selected` is announced with
 * aria-pressed and shown by a check-like border and weight, not by colour alone.
 */
export function Chip({ selected = false, className, type = "button", ...props }: ComponentProps<"button"> & { selected?: boolean }) {
  return (
    <button
      type={type}
      aria-pressed={selected}
      className={cx(
        "inline-flex min-h-9 items-center gap-1.5 rounded-full border px-3 text-sm transition-colors duration-150",
        selected ? "border-2 border-primary bg-primary-soft font-semibold text-fg" : "border-line bg-bg text-fg hover:bg-surface",
        className,
      )}
      {...props}
    />
  );
}
