import { connection } from "next/server";
import { AdCard } from "@/components/search/AdCard";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { getSimilar, type SearchAdCard } from "@/lib/api/search";

/**
 * "Similar ads" under an ad (K-3-12): live ads of the same category, the closest first. Under a
 * sold or ended ad too, which points buyers to live ones (12 §3.6). Nothing when there are none,
 * or when search cannot answer: the ad page does not depend on it. Rendered per request, as the
 * cards say how long ago each ad was posted.
 */
export async function SimilarAds({ id, locale, t }: { id: string; locale: Locale; t: Dictionary }) {
  await connection();
  const ads = await getSimilar(locale, id);

  return <SimilarList ads={ads} locale={locale} t={t} now={new Date()} />;
}

export function SimilarList({ ads, locale, t, now }: { ads: SearchAdCard[]; locale: Locale; t: Dictionary; now: Date }) {
  if (ads.length === 0) return null;

  return (
    <section className="space-y-4 border-t border-line pt-8" aria-labelledby="similar-ads">
      <h2 id="similar-ads" className="text-xl font-bold">
        {t.ad.similar}
      </h2>
      <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:gap-4 lg:grid-cols-4">
        {ads.map((ad) => (
          <li key={ad.id}>
            <AdCard ad={ad} locale={locale} t={t} now={now} layout="grid" />
          </li>
        ))}
      </ul>
    </section>
  );
}
