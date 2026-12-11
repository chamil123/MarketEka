import { AdCard, type CardText } from "@/components/search/AdCard";
import type { Locale } from "@/i18n/config";
import type { SearchAdCard } from "@/lib/api/search";

/**
 * A row of paid placements (K-6-06; BR8): Top ads above the results, Featured ads on the home page
 * and a category's page. Always in its own section, under its own heading, with each card
 * labelled as paid for, so it is never taken for the ads found. Nothing when there are none.
 */
export function PaidRow({
  id,
  title,
  note,
  label,
  ads,
  locale,
  t,
  now,
  layout = "grid",
}: {
  id: string;
  title: string;
  /** Says the row is paid for, under its heading. */
  note: string;
  /** The label on each card ("Top ad", "Featured"). */
  label: string;
  ads: SearchAdCard[];
  locale: Locale;
  t: CardText;
  now: Date;
  layout?: "list" | "grid";
}) {
  if (ads.length === 0) return null;
  return (
    <section aria-labelledby={id} className="space-y-3 rounded-2xl border border-paid/60 bg-paid/10 p-3 md:p-4">
      <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
        <h2 id={id} className="text-lg font-bold">
          {title}
        </h2>
        <p className="text-xs text-muted">{note}</p>
      </div>
      <ul className={layout === "grid" ? "grid grid-cols-2 gap-3 md:grid-cols-4 md:gap-4" : "grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4"}>
        {ads.map((ad) => (
          <li key={ad.id}>
            <AdCard ad={ad} locale={locale} t={t} now={now} layout={layout} paid={label} />
          </li>
        ))}
      </ul>
    </section>
  );
}
