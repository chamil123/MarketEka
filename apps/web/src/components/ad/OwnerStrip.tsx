"use client";

import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { MyAdActions } from "@/components/account/MyAdActions";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { localePath } from "@/i18n/paths";
import { daysLeft } from "@/lib/ads/days";
import { browserApi } from "@/lib/api/browser";
import type { MyListing } from "@/lib/api/posting";

/** The strip's words, picked from the dictionary on the server (`ownerStripText`): the whole dictionary is not sent. */
export type OwnerStripText = {
  title: string;
  manage: string;
  daysLeft: string;
  states: Record<string, string>;
  actions: Dictionary["account"]["myAds"] & { network: string; unknown: string };
};

/**
 * On the seller's own ad (09 §5.4): its status and days left, the way to its status page, and
 * what they may do with it (K-2-14: change, pause, mark sold). Asked for in the browser, after the
 * page is shown: the page itself is the same for everyone, so the edge may keep it (K-3-18). It
 * shows nothing to anyone else.
 */
export function OwnerStrip({ id, locale, t }: { id: string; locale: Locale; t: OwnerStripText }) {
  const api = useMemo(() => browserApi(locale), [locale]);
  const [listing, setListing] = useState<MyListing | null>(null);

  useEffect(() => {
    let live = true;
    api
      .GET("/me/listings/{id}", { params: { path: { id } } })
      .then(({ data }) => {
        if (live) setListing(data ? data.data : null);
      })
      .catch(() => undefined);
    return () => {
      live = false;
    };
  }, [api, id]);

  if (!listing) return null;

  return (
    <aside aria-label={t.title} className="space-y-3 rounded-xl border border-primary bg-primary-soft px-4 py-3 text-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p>
          <span className="font-semibold">{t.title}</span>
          {" · "}
          {t.states[listing.status] ?? listing.status}
          {listing.status === "live" && listing.expires_at ? ` · ${fill(t.daysLeft, { days: daysLeft(listing.expires_at) })}` : ""}
        </p>
        <Link href={localePath(locale, `/account/ads/${listing.id}`)} className="font-semibold text-primary underline">
          {t.manage}
        </Link>
      </div>
      <MyAdActions locale={locale} listing={listing} t={t.actions} compact />
    </aside>
  );
}
