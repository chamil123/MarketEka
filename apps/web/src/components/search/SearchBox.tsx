import { buttonClass } from "@/components/ui/Button";
import { Icon } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { carried, searchPath, type Address } from "@/lib/search/address";
import { WordsInput } from "./WordsInput";

/**
 * The words of a search (K-3-10, 09 §5.2), as a plain GET form: it works without scripts, and
 * searches within what the page already shows (the category, the place, the filters, the order),
 * back on page 1. With scripts, suggestions appear as the buyer types (K-3-09, WordsInput).
 *
 * `hero`: the home page's search, a large white pill with a round button under the tagline. The
 * box inside it has no edge of its own: the pill's thin edge darkens when it has the focus
 * (the owner's choice, 8 Dec 2026), so it never seems to grow.
 */
export function SearchBox({ locale, t, address, hero = false }: { locale: Locale; t: Dictionary["search"]; address: Address; hero?: boolean }) {
  const hidden = carried(address, { key: "q", kind: "options" }).map(([key, value]) => <input key={key} type="hidden" name={key} value={value} />);

  if (hero) {
    return (
      <form
        method="get"
        action={searchPath(locale, address)}
        role="search"
        className="flex items-center gap-2 rounded-full bg-bg p-1.5 shadow-raised ring-1 ring-field/50 transition-shadow duration-150 focus-within:ring-primary/60 focus-within:shadow-overlay"
      >
        {hidden}
        <div className="min-w-0 flex-1">
          <WordsInput id="search-words" locale={locale} label={t.box} listLabel={t.suggestions} defaultValue={address.q ?? ""} address={address} hero />
        </div>
        <button
          type="submit"
          className="inline-flex size-12 shrink-0 items-center justify-center gap-2 rounded-full bg-primary font-semibold text-on-primary shadow-card transition-colors duration-150 hover:bg-primary-hover focus-visible:outline-offset-2 sm:w-auto sm:px-6 md:h-14 md:px-8 md:text-lg"
        >
          <Icon name="search" className="size-5.5" />
          <span className="sr-only sm:not-sr-only">{t.submit}</span>
        </button>
      </form>
    );
  }

  return (
    <form method="get" action={searchPath(locale, address)} role="search" className="flex items-end gap-2">
      {hidden}
      <div className="min-w-0 flex-1">
        <WordsInput id="search-words" locale={locale} label={t.box} listLabel={t.suggestions} defaultValue={address.q ?? ""} address={address} />
      </div>
      <button type="submit" className={buttonClass({ size: "lg" })}>
        <Icon name="search" />
        <span className="sr-only sm:not-sr-only">{t.submit}</span>
      </button>
    </form>
  );
}
