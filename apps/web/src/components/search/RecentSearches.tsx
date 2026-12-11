"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { lastSearch, rememberSearch, type RecentSearch } from "@/lib/search/recent";

function storage(): Storage | undefined {
  try {
    return window.localStorage;
  } catch {
    return undefined;
  }
}

/**
 * Keeps a results page as the buyer's last search, on their device (K-3-11). Renders nothing.
 * Only a search that chose something (words, a category or a place) and found ads is kept.
 */
export function RememberSearch({ locale, search }: { locale: Locale; search: RecentSearch }) {
  useEffect(() => {
    rememberSearch(storage(), locale, search);
  }, [locale, search]);

  return null;
}

/**
 * "Continue: Cars in Kandy" on the home page (09 §5.1). Read after the page has loaded, since
 * only the device knows it: the server sends nothing in its place.
 */
export function ContinueSearch({ locale, text }: { locale: Locale; text: string }) {
  const [recent, setRecent] = useState<RecentSearch | null>(null);

  useEffect(() => {
    setRecent(lastSearch(storage(), locale));
  }, [locale]);

  if (!recent) return null;

  return (
    <Link href={localePath(locale, recent.path)} className="flex min-h-11 items-center gap-3 rounded-xl border border-line bg-bg px-4 py-1.5 shadow-card hover:bg-surface">
      <Icon name="clock" className="text-muted" />
      <span className="min-w-0 flex-1 truncate">{fill(text, { search: recent.label })}</span>
      <Icon name="chevronRight" className="text-muted" />
    </Link>
  );
}
