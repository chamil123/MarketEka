import { Card } from "@/components/ui/Card";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatDate } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import type { SavedSearch } from "@/lib/api/savedSearches";
import { SavedSearchActions } from "./SavedSearchActions";
import { SavedSearchLink } from "./SavedSearchLink";

/** What a saved search looks for, in words: “axio” · Toyota · Axio · Cars. */
export function searchWhat(search: SavedSearch, t: Dictionary): string {
  const parts = [search.q ? `“${search.q}”` : null, ...search.item, search.category?.name ?? null].filter((part): part is string => !!part);
  return parts.length > 0 ? parts.join(" · ") : t.savedSearches.everything;
}

/**
 * The member's saved searches (K-4-12, 09 §5.8 "Saved searches (with alert switch and last
 * match)"): what each looks for and where, a link to its results, its daily alert and when it
 * last found new ads, and removing it. Opening one from here keeps it (K-4-19).
 */
export function SavedSearchList({ searches, locale, t }: { searches: SavedSearch[]; locale: Locale; t: Dictionary }) {
  const s = t.savedSearches;
  if (searches.length === 0) return <p className="text-muted">{s.empty}</p>;

  return (
    <ul className="space-y-3">
      {searches.map((search) => (
        <li key={search.id}>
          <Card className="space-y-2">
            <SavedSearchLink locale={locale} id={search.id} href={localePath(locale, search.path)} className="flex items-start justify-between gap-2 font-semibold text-primary">
              <span>
                {searchWhat(search, t)}
                <span className="font-normal text-muted"> · {search.place?.name ?? t.search.allPlaces}</span>
                {search.filters > 0 ? <span className="font-normal text-muted"> · {fill(s.filters, { count: search.filters })}</span> : null}
              </span>
              <Icon name="chevronRight" className="mt-0.5 size-4" />
            </SavedSearchLink>
            <p className="flex flex-wrap items-center gap-x-2 text-sm text-muted">
              <span className="inline-flex items-center gap-1">
                <Icon name="bell" className="size-4" />
                {search.alerts === "daily" ? s.alertsOn : s.alertsOff}
              </span>
              {search.last_matched_at ? <span>· {fill(s.lastMatch, { date: formatDate(search.last_matched_at, locale) })}</span> : null}
            </p>
            <SavedSearchActions locale={locale} id={search.id} alerts={search.alerts} t={{ toggleOn: s.toggleOn, toggleOff: s.toggleOff, remove: s.remove, unknown: t.errors.unknown }} />
          </Card>
        </li>
      ))}
    </ul>
  );
}
