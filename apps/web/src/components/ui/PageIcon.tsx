import type { ReactNode } from "react";

/**
 * Icons that only server-drawn parts use (the home page's "See all" and category cards, the
 * results' filters). Kept
 * apart from Icon, whose every shape ships to the browser with each client component that draws
 * one (the pages' JavaScript budgets, K-3-19). A client component that needs one of these gets it
 * drawn by the server, as a prop. Same drawing rules as Icon: 24 px outline, decoration only.
 */
const SHAPES = {
  arrowRight: <path d="M5 12h14m-6-6 6 6-6 6" />,
  arrowUpRight: <path d="M7 17 17 7m-8.5 0H17v8.5" />,
  sliders: (
    <>
      <path d="M4 6h9m4 0h3M4 12h3m4 0h9M4 18h11m4 0h1" />
      <circle cx="15" cy="6" r="2" />
      <circle cx="9" cy="12" r="2" />
      <circle cx="17" cy="18" r="2" />
    </>
  ),
} satisfies Record<string, ReactNode>;

export type PageIconName = keyof typeof SHAPES;

export const PAGE_ICON_NAMES = Object.keys(SHAPES) as PageIconName[];

export function PageIcon({ name, className = "size-5" }: { name: PageIconName; className?: string }) {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth={1.75}
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
      focusable="false"
      className={`shrink-0 ${className}`}
    >
      {SHAPES[name]}
    </svg>
  );
}
