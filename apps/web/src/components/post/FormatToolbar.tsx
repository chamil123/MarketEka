"use client";

import { useEffect, type RefObject } from "react";
import { toggleBold, toggleList, type Edit } from "@/lib/ads/description";

export type FormatText = { label: string; bold: string; bullets: string; numbers: string };

/**
 * Bold, a bulleted list and a numbered list for the ad's description (lib/ads/description.ts):
 * each button writes the marks into the text, which is kept as written, and selects the result.
 * Ctrl+B (⌘B) makes the selection bold. The buttons keep the text box's selection when pressed.
 */
export function FormatToolbar({ target, value, onChange, t }: { target: RefObject<HTMLTextAreaElement | null>; value: string; onChange: (value: string) => void; t: FormatText }) {
  const apply = (edit: (value: string, start: number, end: number) => Edit) => {
    const box = target.current;
    if (!box) return;
    const next = edit(value, box.selectionStart, box.selectionEnd);
    onChange(next.value);
    requestAnimationFrame(() => {
      box.focus();
      box.setSelectionRange(next.start, next.end);
    });
  };

  useEffect(() => {
    const box = target.current;
    if (!box) return;
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === "b") {
        event.preventDefault();
        const next = toggleBold(box.value, box.selectionStart, box.selectionEnd);
        onChange(next.value);
        requestAnimationFrame(() => box.setSelectionRange(next.start, next.end));
      }
    };
    box.addEventListener("keydown", onKey);
    return () => box.removeEventListener("keydown", onKey);
  }, [target, onChange]);

  const button =
    "inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-field bg-bg px-3 text-sm text-fg hover:bg-surface focus-visible:outline-2 focus-visible:outline-primary";

  return (
    <div role="toolbar" aria-label={t.label} className="flex flex-wrap gap-1.5">
      <button type="button" className={button} aria-label={t.bold} title={t.bold} onMouseDown={(e) => e.preventDefault()} onClick={() => apply(toggleBold)}>
        <span className="font-bold" aria-hidden="true">
          B
        </span>
      </button>
      <button type="button" className={button} aria-label={t.bullets} title={t.bullets} onMouseDown={(e) => e.preventDefault()} onClick={() => apply((v, s, e) => toggleList(v, s, e, "bullets"))}>
        <span aria-hidden="true">• ≡</span>
      </button>
      <button type="button" className={button} aria-label={t.numbers} title={t.numbers} onMouseDown={(e) => e.preventDefault()} onClick={() => apply((v, s, e) => toggleList(v, s, e, "numbers"))}>
        <span aria-hidden="true">1. ≡</span>
      </button>
    </div>
  );
}
