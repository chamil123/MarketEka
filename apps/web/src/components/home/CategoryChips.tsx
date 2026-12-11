import Link from "next/link";
import { CategoryIcon } from "@/components/ui/CategoryIcon";
import { cx } from "@/components/ui/cx";
import { Icon } from "@/components/ui/Icon";
import { PageIcon } from "@/components/ui/PageIcon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount } from "@/i18n/format";
import type { IconDrawing } from "@/lib/api/categoryIcons";
import { searchHref } from "@/lib/search/address";

/**
 * Cards in view before "More categories": six on a phone (two columns) and a small tablet (three),
 * eight on a tablet (four); a wide screen shows them all, six to a row.
 */
const PHONE = 6;
const TABLET = 8;


/** `drawing`: the category's icon from the catalogue (`drawingFor()`), drawn on the server. */
export type HomeCategory = { slug: string; name: string; count: number | null; drawing?: IconDrawing };

/**
 * The categories on the home page (K-3-11, 09 §5.1), as cards on one soft colour (the owner's choice): the
 * category's colour icon rising out of the card's top edge, its name, how many ads it has, and a round arrow. Each opens its
 * results. On a phone and a tablet the first rows are in view and the rest one tap away under
 * "More categories"; a wide screen shows all. The cards beyond the first rows are in both lists,
 * each hidden where the other shows.
 */
export function CategoryChips({ locale, t, categories }: { locale: Locale; t: Dictionary; categories: HomeCategory[] }) {
  const card = (category: HomeCategory, index: number, folded: boolean) => (
    <li
      key={category.slug}
      className={
        cx(
          // In the cards in view: a tablet adds two, a wide screen the rest.
          !folded && index >= PHONE && (index < TABLET ? "hidden md:block" : "hidden lg:block"),
          // In the folded list: only those not in view on this screen.
          folded && index < TABLET && "md:hidden",
        ) || undefined
      }
    >
      <Link
        href={searchHref(locale, { category: category.slug })}
        className="group relative mt-6 flex h-[calc(100%-1.5rem)] flex-col rounded-2xl border border-line/70 bg-surface px-3 pt-9 pb-2.5 transition duration-200 hover:-translate-y-0.5 hover:border-primary/25 hover:bg-bg hover:shadow-raised"
      >
        <span className="absolute -top-6 start-2.5 transition-transform duration-200 group-hover:-translate-y-0.5 group-hover:scale-105">
          <CategoryIcon drawing={category.drawing} className="size-14 drop-shadow-md md:size-15" />
        </span>
        <span className="text-[0.8125rem] leading-snug font-bold tracking-wide uppercase wrap-anywhere md:text-sm">{category.name}</span>
        <span className="mt-auto flex items-center justify-between gap-2 pt-1.5">
          <span className="text-xs text-muted md:text-[0.8125rem]">
            {category.count === null ? null : category.count === 1 ? t.search.foundOne : fill(t.search.found, { count: formatCount(category.count) })}
          </span>
          <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-bg text-fg shadow-card transition-colors duration-200 group-hover:bg-primary group-hover:text-on-primary">
            <PageIcon name="arrowUpRight" className="size-3.5" />
          </span>
        </span>
      </Link>
    </li>
  );
  const grid = "grid grid-cols-2 gap-x-2.5 gap-y-1 sm:grid-cols-3 md:grid-cols-4 md:gap-x-3 lg:grid-cols-6";

  return (
    <>
      <ul className={grid}>{categories.map((category, index) => card(category, index, false))}</ul>
      {categories.length > PHONE ? (
        <details className={cx("lg:hidden", categories.length <= TABLET && "md:hidden")}>
          <summary className="mt-2 inline-flex min-h-11 cursor-pointer list-none items-center gap-1.5 font-semibold text-primary hover:underline [&::-webkit-details-marker]:hidden">
            {t.home.moreCategories}
            <Icon name="chevronDown" className="size-4 transition-transform duration-150 in-open:rotate-180" />
          </summary>
          <ul className={grid}>{categories.slice(PHONE).map((category, index) => card(category, index + PHONE, true))}</ul>
        </details>
      ) : null}
    </>
  );
}
