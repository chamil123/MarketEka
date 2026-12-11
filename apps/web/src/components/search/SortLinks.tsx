import Link from "next/link";
import { cx } from "@/components/ui/cx";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { SEARCH_SORTS, type SearchSort } from "@/lib/api/search";
import { searchHref, withSort, type Address } from "@/lib/search/address";

/**
 * The order of the results (K-3-08, SRC-05): best match, newest, or by price. Each order is a
 * link to the same search in that order, back on page 1, so it works without scripts and can be
 * shared. The chosen one is marked by a tick, its weight and aria-current, not by colour alone.
 */
export function SortLinks({ locale, t, address, current }: { locale: Locale; t: Dictionary["search"]; address: Address; current: SearchSort }) {
  return (
    <nav aria-label={t.sort} className="flex items-center gap-2">
      <span className="shrink-0 text-sm text-muted" aria-hidden="true">
        {t.sort}:
      </span>
      <ul className="-my-1 flex gap-2 overflow-x-auto py-1">
        {SEARCH_SORTS.map((sort) => {
          const chosen = sort === current;
          return (
            <li key={sort} className="shrink-0">
              <Link
                href={searchHref(locale, withSort(address, sort))}
                rel="nofollow"
                aria-current={chosen ? "true" : undefined}
                className={cx(
                  "inline-flex min-h-11 items-center gap-1.5 rounded-full border px-3 text-sm",
                  chosen ? "border-2 border-primary bg-primary-soft font-semibold" : "border-line hover:bg-surface",
                )}
              >
                {chosen ? <Icon name="check" className="size-4" /> : null}
                {t.sorts[sort]}
              </Link>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
