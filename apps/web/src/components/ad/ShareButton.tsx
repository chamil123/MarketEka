"use client";

import { useEffect, useId, useRef, useState } from "react";
import { cx } from "@/components/ui/cx";
import { Icon, type IconName } from "@/components/ui/Icon";
import { useToast } from "@/components/ui/Toast";
import { track } from "@/lib/analytics/events";

/** The button's words, picked on the server: the whole dictionary is not sent. */
export type ShareText = { share: string; shareCopy: string; shareCopied: string; shareFailed: string; shareWhatsapp: string; shareFacebook: string };

/** WhatsApp's and Facebook's own share pages: the visitor sends the link, from their own account. */
export function shareLinks(url: string, title: string): { whatsapp: string; facebook: string } {
  return {
    whatsapp: `https://wa.me/?text=${encodeURIComponent(`${title}\n${url}`)}`,
    facebook: `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`,
  };
}

/**
 * "Share" on an ad page (D28). On a phone it opens the phone's own share sheet (WhatsApp, Viber,
 * Messenger, whatever is installed); elsewhere a small menu: copy the link, WhatsApp, Facebook.
 * The link is the ad's own address, made on the server, with nothing about the visitor in it.
 * Marketeka sends nothing here: the visitor shares the link themselves (BR11 is about what we send).
 */
export function ShareButton({ url, title, t }: { url: string; title: string; t: ShareText }) {
  const [open, setOpen] = useState(false);
  const toast = useToast();
  const menu = useId();
  const box = useRef<HTMLDivElement>(null);
  const button = useRef<HTMLButtonElement>(null);
  const links = shareLinks(url, title);

  useEffect(() => {
    if (!open) return;
    const close = (event: Event) => {
      if (event instanceof KeyboardEvent && event.key !== "Escape") return;
      if (event instanceof PointerEvent && box.current?.contains(event.target as Node)) return;
      setOpen(false);
      if (event instanceof KeyboardEvent) button.current?.focus();
    };
    document.addEventListener("keydown", close);
    document.addEventListener("pointerdown", close);
    return () => {
      document.removeEventListener("keydown", close);
      document.removeEventListener("pointerdown", close);
    };
  }, [open]);

  async function start() {
    // The phone's own sheet, where there is one and a finger to use it; a computer gets the menu.
    if (typeof navigator.share === "function" && window.matchMedia("(pointer: coarse)").matches) {
      try {
        await navigator.share({ title, url });
        track("ad.share", { method: "native" });
      } catch {
        // Closed without sharing: nothing to say.
      }
      return;
    }
    setOpen((value) => !value);
  }

  async function copy() {
    setOpen(false);
    try {
      await navigator.clipboard.writeText(url);
      toast(t.shareCopied, "success");
      track("ad.share", { method: "copy" });
    } catch {
      toast(t.shareFailed);
    }
  }

  return (
    <div ref={box} className="relative">
      <button
        ref={button}
        type="button"
        aria-expanded={open}
        aria-controls={menu}
        onClick={() => void start()}
        className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border border-line px-3 text-sm font-semibold text-fg"
      >
        <Icon name="share" className="size-5" />
        <span>{t.share}</span>
      </button>
      <ul id={menu} hidden={!open} className="absolute start-0 top-full z-20 mt-1 w-60 rounded-xl border border-line bg-bg p-1 shadow-raised">
        <li>
          <button type="button" onClick={() => void copy()} className={ITEM}>
            <Icon name="link" className="size-5 text-muted" />
            {t.shareCopy}
          </button>
        </li>
        <MenuLink href={links.whatsapp} icon="chat" label={t.shareWhatsapp} onFollow={() => { setOpen(false); track("ad.share", { method: "whatsapp" }); }} />
        <MenuLink href={links.facebook} icon="globe" label={t.shareFacebook} onFollow={() => { setOpen(false); track("ad.share", { method: "facebook" }); }} />
      </ul>
    </div>
  );
}

const ITEM = cx("flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-start text-sm font-medium hover:bg-surface");

function MenuLink({ href, icon, label, onFollow }: { href: string; icon: IconName; label: string; onFollow: () => void }) {
  return (
    <li>
      <a href={href} target="_blank" rel="noopener noreferrer" onClick={onFollow} className={ITEM}>
        <Icon name={icon} className="size-5 text-muted" />
        {label}
      </a>
    </li>
  );
}
