import type { Dictionary } from "@/i18n/dictionaries";
import type { OwnerStripText } from "./OwnerStrip";

/** The owner's strip's words in the page's language (only these go to the browser). */
export function ownerStripText(t: Dictionary): OwnerStripText {
  return {
    title: t.ad.ownerTitle,
    manage: t.ad.manage,
    daysLeft: t.ad.daysLeft,
    states: { live: t.account.ad.live, sold: t.account.ad.sold, expired: t.account.ad.expired, paused: t.account.ad.paused },
    actions: { ...t.account.myAds, network: t.errors.network, unknown: t.errors.unknown },
  };
}
