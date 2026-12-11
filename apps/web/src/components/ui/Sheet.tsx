"use client";

import { useEffect, useId, useRef, type ReactNode } from "react";
import { cx } from "./cx";
import { Icon } from "./Icon";

/**
 * A bottom drawer on phones, within reach of the thumb (09 §1), and a centred dialog on wider
 * screens or with placement="center". Built on the native <dialog>: focus stays inside, Escape
 * and the close button close it, and focus returns to what opened it. A tap on the dimmed page
 * closes it too.
 */
export function Sheet({
  open,
  onClose,
  title,
  closeLabel,
  placement = "bottom",
  children,
}: {
  open: boolean;
  onClose: () => void;
  title: ReactNode;
  closeLabel: string;
  placement?: "bottom" | "center";
  children: ReactNode;
}) {
  const ref = useRef<HTMLDialogElement>(null);
  const titleId = useId();

  useEffect(() => {
    const dialog = ref.current;
    if (!dialog) return;
    if (open && !dialog.open) dialog.showModal();
    if (!open && dialog.open) dialog.close();
  }, [open]);

  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      onClose={onClose}
      onClick={(event) => {
        if (event.target === event.currentTarget) ref.current?.close();
      }}
      className={cx(
        "border border-line bg-bg p-0 text-fg",
        placement === "bottom"
          ? "fixed inset-x-0 top-auto bottom-0 m-0 w-full max-w-full rounded-t-2xl pb-[env(safe-area-inset-bottom)] md:inset-0 md:m-auto md:h-fit md:max-w-lg md:rounded-xl md:pb-0"
          : "m-auto w-[calc(100%-2rem)] max-w-lg rounded-xl",
      )}
    >
      <div className="flex items-center justify-between gap-3 border-b border-line px-4 py-2">
        <h2 id={titleId} className="text-lg font-semibold">
          {title}
        </h2>
        <button
          type="button"
          onClick={() => ref.current?.close()}
          aria-label={closeLabel}
          className="-mr-2 inline-flex size-11 items-center justify-center rounded-xl text-muted hover:bg-surface hover:text-fg"
        >
          <Icon name="close" />
        </button>
      </div>
      <div className="max-h-[70dvh] overflow-y-auto p-4">{children}</div>
    </dialog>
  );
}
