import { Banner } from "@/components/ui/Banner";
import { Icon } from "@/components/ui/Icon";

/*
 * The installable web app's parts of a page (K-4-23). Drawn on the server, the same for everyone;
 * the app script (lib/pwa/saver.ts, first in <body>) and CSS (globals.css) bring them to life, so
 * they add nothing to the page's JavaScript.
 */

/** Shown while the device is offline (<html data-offline>): the page may be a copy kept on it. */
export function OfflineNote({ text }: { text: string }) {
  return (
    <div data-offline-only="" className="mx-auto w-full max-w-6xl px-4 pt-3">
      <Banner tone="caution" role="status">
        {text}
      </Banner>
    </div>
  );
}

/** The data saver switch, in the foot of every page: the choice is kept on this device. */
export function DataSaverSwitch({ label, on, off, hint, className = "text-muted hover:text-fg" }: { label: string; on: string; off: string; hint: string; className?: string }) {
  return (
    <button
      type="button"
      data-saver-toggle=""
      // The app script sets it to the device's choice before the page is used.
      aria-pressed="false"
      suppressHydrationWarning
      title={hint}
      className={`inline-flex min-h-11 items-center gap-1.5 underline ${className}`}
    >
      <Icon name="image" className="size-4" />
      <span>
        {label}: <span data-saver-state="on">{on}</span>
        <span data-saver-state="off">{off}</span>
      </span>
    </button>
  );
}

/** Under an ad's photos while data saver is on: shows the rest of them. Hidden otherwise. */
export function ShowAllPhotos({ label }: { label: string }) {
  return (
    <button type="button" data-saver-only="" data-saver-show="" className="min-h-11 items-center gap-2 text-sm text-primary underline">
      <Icon name="image" className="size-4" />
      {label}
    </button>
  );
}
