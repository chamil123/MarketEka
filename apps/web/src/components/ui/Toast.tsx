"use client";

import { createContext, useCallback, useContext, useRef, useState, type ReactNode } from "react";
import { cx } from "./cx";
import { Icon, type IconName } from "./Icon";

/**
 * Short confirmations after an action ("A new code is on its way"). They appear above the bottom
 * navigation, are announced politely by screen readers, and go after six seconds. Never use a
 * toast for an error a person must act on: put that next to the field, or in a Banner.
 */
export type ToastTone = "info" | "success";

type Toast = { id: number; message: string; tone: ToastTone };

const TONES: Record<ToastTone, { icon: IconName; className: string }> = {
  info: { icon: "info", className: "text-primary" },
  success: { icon: "check", className: "text-success" },
};

const ToastContext = createContext<(message: string, tone?: ToastTone) => void>(() => {});

export function ToastProvider({ closeLabel, children }: { closeLabel: string; children: ReactNode }) {
  const [toasts, setToasts] = useState<Toast[]>([]);
  const next = useRef(0);

  const dismiss = useCallback((id: number) => setToasts((all) => all.filter((toast) => toast.id !== id)), []);

  const show = useCallback(
    (message: string, tone: ToastTone = "info") => {
      const id = ++next.current;
      setToasts((all) => [...all.slice(-2), { id, message, tone }]);
      window.setTimeout(() => dismiss(id), 6000);
    },
    [dismiss],
  );

  return (
    <ToastContext value={show}>
      {children}
      <div
        aria-live="polite"
        className="pointer-events-none fixed inset-x-0 bottom-20 z-30 flex flex-col items-center gap-2 px-4 md:bottom-6"
      >
        {toasts.map((toast) => (
          <div
            key={toast.id}
            className="pointer-events-auto flex w-full max-w-md items-center gap-3 rounded-xl border border-line bg-bg py-2 pr-2 pl-3 shadow-sm"
          >
            <span className={TONES[toast.tone].className}>
              <Icon name={TONES[toast.tone].icon} />
            </span>
            <p className="flex-1">{toast.message}</p>
            <button
              type="button"
              onClick={() => dismiss(toast.id)}
              aria-label={closeLabel}
              className={cx("inline-flex size-10 items-center justify-center rounded-lg text-muted hover:bg-surface hover:text-fg")}
            >
              <Icon name="close" className="size-4" />
            </button>
          </div>
        ))}
      </div>
    </ToastContext>
  );
}

/** Shows a toast: const toast = useToast(); toast(t.signIn.codeResent). */
export function useToast() {
  return useContext(ToastContext);
}
