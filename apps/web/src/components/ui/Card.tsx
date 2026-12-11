import type { ComponentProps } from "react";
import { cx } from "./cx";

/** A 12 px card with a 1 px border and a hairline shadow: cheap to draw, calm to look at (09 §2). */
export function Card({ className, ...props }: ComponentProps<"div">) {
  return <div className={cx("rounded-xl border border-line bg-bg p-4 shadow-card", className)} {...props} />;
}
