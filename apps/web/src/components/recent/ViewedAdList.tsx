import type { ReactNode } from "react";
import { AdCard, type CardText } from "@/components/search/AdCard";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatRelative } from "@/i18n/format";
import type { ViewedAd } from "@/lib/api/viewed";

export type ViewedText = { card: CardText; recent: Dictionary["recent"] };

/**
 * Recently viewed ads (K-4-15, 09 §5.8), the latest first, as cards: when each was opened, and
 * whether it is still on the site. Drawn on the server for a member and in the browser for a
 * guest, whose list is on their device, so it takes only the words it needs. Under each card,
 * `remove` draws the button that takes it off the list (a member's account or the device).
 */
export function ViewedAdList({ ads, locale, t, now, remove }: { ads: ViewedAd[]; locale: Locale; t: ViewedText; now: Date; remove?: (viewed: ViewedAd) => ReactNode }) {
  if (ads.length === 0) return <p className="text-muted">{t.recent.empty}</p>;

  return (
    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
      {ads.map((viewed, index) => (
        <li key={viewed.ad.id} className="space-y-1">
          <AdCard ad={viewed.ad} locale={locale} t={t.card} now={now} layout="grid" priority={index < 2} level={2} />
          {viewed.viewed_at ? <p className="text-xs text-muted">{fill(t.recent.viewed, { time: formatRelative(viewed.viewed_at, locale, now) })}</p> : null}
          {viewed.available ? null : (
            <p className="flex items-center gap-1 text-sm text-muted">
              <Icon name="info" className="size-4" />
              {t.recent.unavailable}
            </p>
          )}
          {remove?.(viewed)}
        </li>
      ))}
    </ul>
  );
}
