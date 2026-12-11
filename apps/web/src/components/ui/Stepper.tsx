import { cx } from "./cx";
import { Icon } from "./Icon";

/**
 * Steps of a flow (sign-in, the posting wizard): "Step 2 of 5" in words, the current step marked
 * with aria-current="step", and done steps with a check. `current` counts from 1.
 */
export function Stepper({ steps, current, label, stepOf }: { steps: string[]; current: number; label: string; stepOf: string }) {
  return (
    <nav aria-label={label} className="space-y-2">
      <p className="text-sm text-muted">{stepOf}</p>
      <ol className="flex gap-2">
        {steps.map((step, index) => {
          const number = index + 1;
          const done = number < current;
          const now = number === current;

          return (
            <li key={step} aria-current={now ? "step" : undefined} className="flex min-w-0 flex-1 flex-col gap-1.5">
              <span className={cx("h-1.5 rounded-full", done || now ? "bg-primary" : "bg-line")} />
              <span className={cx("flex items-center gap-1 text-sm", now ? "font-semibold text-fg" : "text-muted")}>
                {done ? <Icon name="check" className="size-4 text-primary" /> : null}
                <span className="truncate">{step}</span>
              </span>
            </li>
          );
        })}
      </ol>
    </nav>
  );
}
