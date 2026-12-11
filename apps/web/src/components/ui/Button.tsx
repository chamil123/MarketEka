import Link from "next/link";
import type { ComponentProps } from "react";
import { cx } from "./cx";

export type ButtonVariant = "primary" | "secondary" | "ghost" | "danger";
export type ButtonSize = "sm" | "md" | "lg";

type Look = { variant?: ButtonVariant; size?: ButtonSize; block?: boolean };

const VARIANTS: Record<ButtonVariant, string> = {
  primary: "bg-primary text-on-primary shadow-card hover:bg-primary-hover",
  secondary: "border border-line bg-bg text-fg shadow-card hover:border-field hover:bg-surface",
  ghost: "text-primary hover:bg-surface",
  danger: "bg-danger text-on-danger hover:opacity-90",
};

// Touch targets of 44 px and more (09 §1: one hand, one thumb); "sm" only beside larger targets.
const SIZES: Record<ButtonSize, string> = {
  sm: "min-h-9 px-3 text-sm",
  md: "min-h-11 px-4",
  lg: "min-h-12 px-5 text-lg",
};

/** The classes of a button, for anything that must look like one (a Link, a label). */
export function buttonClass({ variant = "primary", size = "md", block = false }: Look = {}): string {
  return cx(
    "inline-flex items-center justify-center gap-2 rounded-xl font-semibold transition duration-150 active:translate-y-px",
    "disabled:cursor-not-allowed disabled:opacity-60 aria-disabled:cursor-not-allowed aria-disabled:opacity-60",
    VARIANTS[variant],
    SIZES[size],
    block && "w-full",
  );
}

/**
 * A button. `busy` keeps it disabled while its action runs; the caller changes the words
 * ("Sending…"), so the state is not shown by a spinner alone.
 */
export function Button({
  variant,
  size,
  block,
  busy = false,
  className,
  type = "button",
  disabled,
  ...props
}: ComponentProps<"button"> & Look & { busy?: boolean }) {
  return (
    <button
      type={type}
      disabled={disabled || busy}
      aria-busy={busy || undefined}
      className={cx(buttonClass({ variant, size, block }), className)}
      {...props}
    />
  );
}

/** A link that looks like a button: for actions that go somewhere ("Post an ad"). */
export function ButtonLink({ variant, size, block, className, ...props }: ComponentProps<typeof Link> & Look) {
  return <Link className={cx(buttonClass({ variant, size, block }), className)} {...props} />;
}
