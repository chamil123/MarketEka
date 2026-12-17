import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount, formatDate } from "@/i18n/format";
import type { BoostResult } from "@/lib/api/figures";

type Text = Dictionary["account"]["myAds"]["boostResults"];

/**
 * What each boost of the ad did (K-5-08, BIZ-04; 04 "proof of delivery for every rupee"): its
 * name and days, then the views and contacts while it ran beside as many days just before, in a
 * small table, so the seller sees what the money bought.
 */
export function BoostResults({ results, locale, t }: { results: BoostResult[]; locale: Locale; t: Text }) {
  if (results.length === 0) return null;

  return (
    <section aria-labelledby="boost-results" className="space-y-3">
      <h2 id="boost-results" className="font-semibold">
        {t.title}
      </h2>
      <p className="text-sm text-muted">{t.intro}</p>
      <ul className="space-y-3">
        {results.map((result) => (
          <li key={`${result.product}-${result.starts_at}`} className="space-y-2 rounded-xl border border-line p-3">
            <p className="font-semibold">
              {result.name || result.placement}
              <span className="ms-2 text-sm font-normal text-muted">
                {formatDate(result.starts_at, locale)} · {fill(t.days, { days: result.days })}
              </span>
            </p>
            {result.running ? <p className="text-xs text-muted">{t.running}</p> : null}
            <table className="w-full text-sm">
              <thead>
                <tr className="text-muted">
                  <td />
                  <th scope="col" className="py-1 text-end font-medium">
                    {t.before}
                  </th>
                  <th scope="col" className="py-1 text-end font-medium">
                    {t.during}
                  </th>
                </tr>
              </thead>
              <tbody>
                {(["views", "contacts"] as const).map((key) => (
                  <tr key={key} className="border-t border-line">
                    <th scope="row" className="py-1 text-start font-medium">
                      {t[key]}
                    </th>
                    <td className="py-1 text-end tabular-nums">{formatCount(result.before[key])}</td>
                    <td className="py-1 text-end font-semibold tabular-nums">{formatCount(result.during[key])}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </li>
        ))}
      </ul>
    </section>
  );
}
