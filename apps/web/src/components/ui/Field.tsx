import type { ComponentProps, ReactNode } from "react";
import { cx } from "./cx";
import { Icon, type IconName } from "./Icon";

/**
 * Form fields with their label, hint and error built in, so no field can lack a label
 * (09 §2, WCAG 2.2 AA). The hint and the error are tied to the control with aria-describedby,
 * and an error says what to do ("Enter a Sri Lankan mobile number, such as 077 123 4567").
 */
type Labelled = {
  id: string;
  label: ReactNode;
  hint?: ReactNode;
  error?: ReactNode;
};

/**
 * The look of every text box, text area and select: a quiet box with a 1 px edge, and when
 * focused that edge turns the primary colour with a soft halo around it, drawn on the box itself (a
 * box-shadow), so the box never seems to grow (light and thin: the owner's choice, 8 Dec 2026). The page's usual focus outline, set apart from the control,
 * is replaced here only.
 */
const CONTROL =
  "block w-full rounded-xl border bg-bg px-3.5 text-base text-fg shadow-card placeholder:text-muted transition-[border-color,box-shadow] duration-150 " +
  "focus-visible:outline-none disabled:cursor-not-allowed disabled:bg-surface disabled:opacity-70";

const FOCUS = "focus-visible:border-primary focus-visible:shadow-[0_0_0_4px_color-mix(in_oklab,var(--color-primary)_14%,transparent)]";
const FOCUS_INVALID = "focus-visible:shadow-[0_0_0_4px_color-mix(in_oklab,var(--color-danger)_14%,transparent)]";

function controlClass(invalid: boolean, extra?: string): string {
  // The edge has 3:1 contrast against the page (WCAG 1.4.11, K-4-26): `field`, not the cards' `line`.
  return cx(CONTROL, invalid ? cx("border-danger", FOCUS_INVALID) : cx("border-field hover:border-muted", FOCUS), extra);
}

function describedBy(id: string, hint: ReactNode, error: ReactNode): string | undefined {
  return cx(hint ? `${id}-hint` : undefined, error ? `${id}-error` : undefined) || undefined;
}

function Frame({ id, label, hint, error, children }: Labelled & { children: ReactNode }) {
  return (
    <div className="space-y-1.5">
      <label htmlFor={id} className="block font-semibold">
        {label}
      </label>
      {hint ? (
        <p id={`${id}-hint`} className="text-sm text-muted">
          {hint}
        </p>
      ) : null}
      {children}
      {error ? (
        <p id={`${id}-error`} className="flex items-start gap-1.5 text-sm font-medium text-danger">
          <Icon name="alert" className="mt-0.5 size-4" />
          <span>{error}</span>
        </p>
      ) : null}
    </div>
  );
}

/** `leading`: an icon drawn inside the field, before the words (the search box's magnifier). */
export function TextField({ id, label, hint, error, className, leading, ...input }: Labelled & ComponentProps<"input"> & { leading?: IconName }) {
  const control = (
    <input
      id={id}
      aria-invalid={error ? true : undefined}
      aria-describedby={describedBy(id, hint, error)}
      className={controlClass(Boolean(error), cx("min-h-11 py-2", leading && "ps-11", className))}
      {...input}
    />
  );
  return (
    <Frame id={id} label={label} hint={hint} error={error}>
      {leading ? (
        <div className="relative">
          <span className="pointer-events-none absolute inset-y-0 start-3.5 flex items-center text-muted">
            <Icon name={leading} />
          </span>
          {control}
        </div>
      ) : (
        control
      )}
    </Frame>
  );
}

/** `toolbar`: buttons drawn between the hint and the box (the description's formatting). */
export function TextAreaField({ id, label, hint, error, className, toolbar, ...textarea }: Labelled & ComponentProps<"textarea"> & { toolbar?: ReactNode }) {
  return (
    <Frame id={id} label={label} hint={hint} error={error}>
      {toolbar}
      <textarea
        id={id}
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy(id, hint, error)}
        className={controlClass(Boolean(error), cx("min-h-28 py-2.5", className))}
        {...textarea}
      />
    </Frame>
  );
}

/** A native select: the phone's own picker is the fastest and most accessible one. */
export function SelectField({ id, label, hint, error, className, children, ...select }: Labelled & ComponentProps<"select">) {
  return (
    <Frame id={id} label={label} hint={hint} error={error}>
      <div className="relative">
        <select
          id={id}
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy(id, hint, error)}
          className={controlClass(Boolean(error), cx("min-h-11 appearance-none py-2 pe-10", className))}
          {...select}
        >
          {children}
        </select>
        <span className="pointer-events-none absolute inset-y-0 end-3 flex items-center text-muted">
          <Icon name="chevronDown" className="size-4.5" />
        </span>
      </div>
    </Frame>
  );
}

/**
 * A yes or no that a person states themselves (a consent, "I am 18 or older"): never ticked in
 * advance by the page. The whole row is the touch target.
 */
export function CheckboxField({ id, label, hint, error, className, ...input }: Labelled & Omit<ComponentProps<"input">, "type">) {
  return (
    <div className={cx("space-y-1.5", className)}>
      <label htmlFor={id} className="flex min-h-11 cursor-pointer items-start gap-3 rounded-xl py-1.5">
        <input
          id={id}
          type="checkbox"
          aria-invalid={error ? true : undefined}
          aria-describedby={describedBy(id, hint, error)}
          className="mt-0.5 size-5 shrink-0 accent-primary"
          {...input}
        />
        <span>
          <span className="block">{label}</span>
          {hint ? (
            <span id={`${id}-hint`} className="block text-sm text-muted">
              {hint}
            </span>
          ) : null}
        </span>
      </label>
      {error ? (
        <p id={`${id}-error`} className="flex items-start gap-1.5 text-sm font-medium text-danger">
          <Icon name="alert" className="mt-0.5 size-4" />
          <span>{error}</span>
        </p>
      ) : null}
    </div>
  );
}
