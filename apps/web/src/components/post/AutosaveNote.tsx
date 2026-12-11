import type { AutosaveStatus } from "@/lib/posting/autosave";
import type { Dictionary } from "@/i18n/dictionaries";

/**
 * A quiet line under a posting form saying whether what was typed is saved (K-2-09), read out by
 * screen readers when it changes. Nothing is shown before the first change.
 */
export function AutosaveNote({ status, t }: { status: AutosaveStatus; t: Dictionary["post"]["autosave"] }) {
  const text = status === "saving" ? t.saving : status === "saved" ? t.saved : status === "failed" ? t.failed : "";

  return (
    <p aria-live="polite" className={`min-h-5 text-sm ${status === "failed" ? "text-warning" : "text-muted"}`}>
      {text}
    </p>
  );
}
