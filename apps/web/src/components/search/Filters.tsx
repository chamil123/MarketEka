import Link from "next/link";
import type { ReactNode } from "react";
import { buttonClass } from "@/components/ui/Button";
import { cx } from "@/components/ui/cx";
import { SelectField, TextField } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount } from "@/i18n/format";
import type { SearchData, SearchFilter } from "@/lib/api/search";
import { carried, chosenCount, clearFilter, clearFilters, inCategory, inPlace, searchHref, searchPath, toggleValue, toggleYes, withRadius, type Address } from "@/lib/search/address";

/** Values shown before "Show all": enough for fuel or condition, a start for brands. */
const SHORT_LIST = 8;

/**
 * The filters of a results page (K-3-06, SRC-03), drawn from what the API lists: nothing here
 * knows a category, a place or a field. The category and the place (K-3-07) are trees: the way
 * back up, the chosen one, and the ones below it with their counts. Each value is a link to the same search with it chosen or taken
 * off, and each range is a small form, so filtering works without scripts and every state has
 * an address. Used twice on the page: in the side panel on wide screens and in the sheet on
 * phones, each with its own `idPrefix` so that labels stay tied to their own inputs.
 */
export function Filters({
  locale,
  t,
  address,
  search,
  idPrefix,
}: {
  locale: Locale;
  t: Dictionary["search"];
  address: Address;
  search: Pick<SearchData, "filters" | "categories" | "category" | "place" | "places"> & { radius?: SearchData["radius"] };
  idPrefix: string;
}) {
  const { filters, categories, category, place, places, radius } = search;

  return (
    <div className="space-y-6">
      {category || categories.length > 0 ? (
        <Group label={t.category}>
          <Tree
            up={category ? [{ href: searchHref(locale, inCategory(address, null)), label: t.allCategories }] : []}
            current={category?.name ?? null}
            below={categories.map((item) => ({ key: item.slug, href: searchHref(locale, inCategory(address, item.slug)), label: item.name, count: item.count }))}
            more={t.showAll}
          />
        </Group>
      ) : null}

      {place || places.length > 0 ? (
        <Group label={t.place}>
          <Tree
            up={
              place
                ? [
                    { href: searchHref(locale, inPlace(address, null)), label: t.allPlaces },
                    ...place.path.map((above) => ({ href: searchHref(locale, inPlace(address, above.slug)), label: above.name })),
                  ]
                : []
            }
            current={place?.name ?? null}
            below={places.map((item) => ({ key: item.slug, href: searchHref(locale, inPlace(address, item.slug)), label: item.name, count: item.count }))}
            more={t.showAll}
          />
        </Group>
      ) : null}

      {place && radius && radius.choices.length > 0 ? (
        // Radius search (K-5-14): the towns within a distance of the chosen town, as the API offers them.
        <Group label={t.distance}>
          <ul>
            <Pick href={searchHref(locale, withRadius(address, null))} label={fill(t.distanceNone, { place: place.name })} selected={radius.km === null} chosenWord={t.chosen} />
            {radius.choices.map((km) => (
              <Pick key={km} href={searchHref(locale, withRadius(address, km))} label={fill(t.distanceWithin, { km, place: place.name })} selected={radius.km === km} chosenWord={t.chosen} />
            ))}
          </ul>
          <p className="px-2 text-xs text-muted">{t.distanceNote}</p>
        </Group>
      ) : null}

      {filters.map((filter) => (
        <Group
          key={filter.key}
          label={filter.label}
          clear={
            filter.selected ? (
              <Link href={searchHref(locale, clearFilter(address, filters, filter))} rel="nofollow" className="text-sm text-primary underline">
                {t.clear}
                <span className="sr-only"> {filter.label}</span>
              </Link>
            ) : null
          }
        >
          {filter.kind === "options" ? (
            <Options filter={filter} href={(value) => searchHref(locale, toggleValue(address, filters, filter, value))} t={t} />
          ) : filter.kind === "toggle" ? (
            <ul>
              <Choice href={searchHref(locale, toggleYes(address, filter))} label={filter.label} count={filter.count ?? 0} selected={filter.selected} chosenWord={t.chosen} />
            </ul>
          ) : (
            <Range filter={filter} locale={locale} address={address} t={t} id={`${idPrefix}-${filter.key}`} />
          )}
        </Group>
      ))}

      {chosenCount(filters) > 0 ? (
        <Link href={searchHref(locale, clearFilters(address))} rel="nofollow" className={buttonClass({ variant: "secondary", block: true })}>
          {t.clearAll}
        </Link>
      ) : null}
    </div>
  );
}

function Group({ label, clear, children }: { label: string; clear?: ReactNode; children: ReactNode }) {
  return (
    <section className="space-y-1.5">
      <div className="flex items-baseline justify-between gap-3">
        <h3 className="font-semibold">{label}</h3>
        {clear}
      </div>
      {children}
    </section>
  );
}

/**
 * A category or a place: links back up to the wider ones, the chosen one (said to a screen reader
 * as the current one), and the narrower ones with their counts, indented under it.
 */
function Tree({
  up,
  current,
  below,
  more,
}: {
  up: { href: string; label: string }[];
  current: string | null;
  below: { key: string; href: string; label: string; count: number }[];
  more: string;
}) {
  return (
    <>
      {current ? (
        <ul>
          {up.map((item) => (
            <li key={item.href}>
              <Link href={item.href} className="flex min-h-11 items-center gap-2 rounded-xl px-2 text-primary hover:bg-surface">
                <Icon name="chevronLeft" className="size-4" />
                {item.label}
              </Link>
            </li>
          ))}
          <li className="flex min-h-11 items-center px-2 font-semibold" aria-current="true">
            {current}
          </li>
        </ul>
      ) : null}
      <ShortList
        more={more}
        open={false}
        rows={below.map((item) => (
          <li key={item.key}>
            <Link href={item.href} className={cx("flex min-h-11 items-center justify-between gap-3 rounded-xl px-2 hover:bg-surface", current && "pl-6")}>
              <span>{item.label}</span>
              <Count value={item.count} />
            </Link>
          </li>
        ))}
      />
    </>
  );
}

/**
 * A list that keeps its first few rows in view and the rest one tap away. `open` shows them all
 * from the start: a list with something chosen in its tail never hides it.
 */
function ShortList({ rows, more, open }: { rows: ReactNode[]; more: string; open: boolean }) {
  if (rows.length <= SHORT_LIST + 2) return rows.length > 0 ? <ul>{rows}</ul> : null;

  return (
    <>
      <ul>{rows.slice(0, SHORT_LIST)}</ul>
      <details open={open}>
        <summary className="flex min-h-11 cursor-pointer items-center px-2 text-primary underline">{fill(more, { count: rows.length })}</summary>
        <ul>{rows.slice(SHORT_LIST)}</ul>
      </details>
    </>
  );
}

function Count({ value }: { value: number }) {
  return <span className="shrink-0 text-sm text-muted tabular-nums">{formatCount(value)}</span>;
}

/**
 * One value: a link drawn as a tick box. Chosen is shown by the tick and the weight, and said in
 * words to a screen reader, never by colour alone.
 */
function Choice({ href, label, count, selected, chosenWord }: { href: string; label: string; count: number; selected: boolean; chosenWord: string }) {
  return (
    <li>
      <Link href={href} rel="nofollow" className={cx("flex min-h-11 items-center gap-3 rounded-xl px-2 hover:bg-surface", selected && "font-semibold")}>
        <span className={cx("flex size-5 shrink-0 items-center justify-center rounded border", selected ? "border-primary bg-primary text-on-primary" : "border-muted")}>
          {selected ? <Icon name="check" className="size-4" /> : null}
        </span>
        <span className="min-w-0 flex-1">
          {label}
          {selected ? <span className="sr-only"> ({chosenWord})</span> : null}
        </span>
        <Count value={count} />
      </Link>
    </li>
  );
}

/** One of several choices of which exactly one holds (a distance): a link, marked when it is the chosen one. */
function Pick({ href, label, selected, chosenWord }: { href: string; label: string; selected: boolean; chosenWord: string }) {
  return (
    <li>
      <Link href={href} rel="nofollow" aria-current={selected ? "true" : undefined} className={cx("flex min-h-11 items-center gap-3 rounded-xl px-2 hover:bg-surface", selected && "font-semibold")}>
        <span className={cx("flex size-5 shrink-0 items-center justify-center rounded-full border", selected ? "border-primary bg-primary text-on-primary" : "border-muted")}>
          {selected ? <Icon name="check" className="size-4" /> : null}
        </span>
        <span className="min-w-0 flex-1">
          {label}
          {selected ? <span className="sr-only"> ({chosenWord})</span> : null}
        </span>
      </Link>
    </li>
  );
}

/** A list of values; a long one keeps its first few in view and the rest one tap away. */
function Options({ filter, href, t }: { filter: SearchFilter; href: (value: string) => string; t: Dictionary["search"] }) {
  return (
    <ShortList
      more={t.showAll}
      open={filter.options.slice(SHORT_LIST).some((option) => option.selected)}
      rows={filter.options.map((option) => (
        <Choice key={option.value} href={href(option.value)} label={option.label} count={option.count} selected={option.selected} chosenWord={t.chosen} />
      ))}
    />
  );
}

/**
 * From and to, sent as a plain GET form that carries the rest of the search. An empty box is an
 * open bound. Chosen bounds come back in the unit the buyer chose (`unit`), which stays chosen.
 */
function Range({ filter, locale, address, t, id }: { filter: SearchFilter; locale: Locale; address: Address; t: Dictionary["search"]; id: string }) {
  const hint = filter.key === "price" ? t.rupees : undefined;

  return (
    <form method="get" action={searchPath(locale, address)} className="space-y-2">
      {carried(address, filter).map(([key, value]) => (
        <input key={key} type="hidden" name={key} value={value} />
      ))}
      <div className="grid grid-cols-2 gap-2">
        <TextField id={`${id}-min`} name={`${filter.key}_min`} label={<Bound word={t.from} of={filter.label} />} defaultValue={filter.min ?? ""} inputMode="decimal" autoComplete="off" />
        <TextField id={`${id}-max`} name={`${filter.key}_max`} label={<Bound word={t.to} of={filter.label} />} defaultValue={filter.max ?? ""} inputMode="decimal" autoComplete="off" />
      </div>
      {hint ? <p className="text-sm text-muted">{hint}</p> : null}
      {filter.units.length > 1 ? (
        <SelectField id={`${id}-unit`} name={`${filter.key}_unit`} label={<Bound word={t.unit} of={filter.label} />} defaultValue={filter.unit ?? filter.units[0].key}>
          {filter.units.map((unit) => (
            <option key={unit.key} value={unit.key}>
              {unit.label}
            </option>
          ))}
        </SelectField>
      ) : filter.units.length === 1 ? (
        <p className="text-sm text-muted">{filter.units[0].label}</p>
      ) : null}
      <button type="submit" className={buttonClass({ variant: "secondary", size: "md", block: true })}>
        {t.apply}
        <span className="sr-only"> {filter.label}</span>
      </button>
    </form>
  );
}

/** "From" on screen, "From, Price" to a screen reader: several ranges share the page. */
function Bound({ word, of }: { word: string; of: string }) {
  return (
    <span className="text-sm font-normal">
      {word}
      <span className="sr-only">, {of}</span>
    </span>
  );
}
