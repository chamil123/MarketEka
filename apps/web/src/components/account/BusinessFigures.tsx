import Link from "next/link";
import { Banner } from "@/components/ui/Banner";
import { Button, ButtonLink } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState } from "@/components/ui/Feedback";
import { SelectField } from "@/components/ui/Field";
import { Icon, type IconName } from "@/components/ui/Icon";
import type { Locale } from "@/i18n/config";
import type { Dictionary } from "@/i18n/dictionaries";
import { fill } from "@/i18n/fill";
import { formatCount, formatDate } from "@/i18n/format";
import { localePath } from "@/i18n/paths";
import { adPath } from "@/lib/ads/url";
import { change, getBusinessFigures, type BusinessFigures, type FigureAd, type FigureCounts, type FigureFilters, type FiguresAnswer } from "@/lib/api/figures";
import { signInPath } from "@/lib/auth/redirect";
import { FilterLink, FilterRow } from "./FilterLinks";

type Text = Dictionary["account"]["business"]["figures"];

const PATH = "/account/business/figures";

/** The figures' address: /{lang}/account/business/figures, with its period and member. */
export function figuresHref(locale: Locale, filters: FigureFilters): string {
  const query = new URLSearchParams(
    Object.entries(filters)
      .filter(([, value]) => value !== undefined && value !== "")
      .map(([key, value]) => [key, String(value)]),
  ).toString();
  return `${localePath(locale, PATH)}${query ? `?${query}` : ""}`;
}

/** Reads the figures the member may see (the session's), then draws them. Render inside <Suspense>. */
export async function BusinessFiguresArea({ locale, t, filters }: { locale: Locale; t: Dictionary; filters: FigureFilters }) {
  const answer = await getBusinessFigures(locale, filters);
  return <BusinessFiguresScreen answer={answer} filters={filters} locale={locale} t={t} />;
}

/**
 * A business's analytics (K-5-08, BIZ-04; 09 §5.10 "Analytics"): the period (and whose ads), the
 * totals beside the days before, the views of each day as bars with a table of every day, the ads
 * by views beside their category's average, and the live ads seen but never contacted, with what
 * often helps. Figures, never praise or blame; every change is said in words, not by colour.
 */
export function BusinessFiguresScreen({ answer, filters, locale, t }: { answer: FiguresAnswer; filters: FigureFilters; locale: Locale; t: Dictionary }) {
  const f = t.account.business.figures;

  if (answer.status === "guest") {
    return (
      <Card className="space-y-4">
        <p>{f.guest}</p>
        <ButtonLink href={signInPath(locale, figuresHref(locale, {}))} size="lg" block>
          {t.account.signIn}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status === "none" || answer.status === "notVerified") {
    return (
      <Card className="space-y-4">
        <p>{answer.status === "none" ? f.none : f.notVerified}</p>
        <ButtonLink href={localePath(locale, "/account/business")} variant="secondary" block>
          {f.account}
        </ButtonLink>
      </Card>
    );
  }
  if (answer.status !== "ok") {
    return (
      <Banner tone="caution" role="alert">
        {answer.status === "closed" ? t.account.business.closed : t.account.business.unavailable}
      </Banner>
    );
  }

  const { data, meta } = answer.figures;
  const range = fill(f.range, { from: formatDate(data.from, locale), to: formatDate(data.to, locale) });

  return (
    <div className="space-y-5">
      <p className="text-sm text-muted">{meta.whole_team ? f.wholeTeam : f.agentNote}</p>
      <Period locale={locale} filters={filters} days={data.days} meta={meta} t={f} />

      <section aria-labelledby="figures-totals" className="space-y-3">
        <h2 id="figures-totals" className="text-lg font-semibold">
          {f.totals} <span className="text-sm font-normal text-muted">({range})</span>
        </h2>
        <Totals now={data.totals} before={data.previous} days={data.days} t={f} />
      </section>

      {data.totals.views === 0 && data.totals.contacts === 0 && data.ads.length === 0 ? (
        <EmptyState title={f.empty} />
      ) : (
        <>
          <DailyViews series={data.series} from={data.from} to={data.to} locale={locale} t={f} />
          <section aria-labelledby="figures-quiet" className="space-y-2">
            <h2 id="figures-quiet" className="text-lg font-semibold">
              {f.quiet}
            </h2>
            <p className="text-sm text-muted">{fill(f.quietIntro, { min: meta.quiet_min_views })}</p>
            {data.quiet.length === 0 ? <p className="text-sm">{f.quietNone}</p> : <AdList ads={data.quiet} locale={locale} t={f} />}
          </section>
          <section aria-labelledby="figures-ads" className="space-y-2">
            <h2 id="figures-ads" className="text-lg font-semibold">
              {f.ads}
            </h2>
            {data.ads_total > data.ads.length ? <p className="text-sm text-muted">{fill(f.adsMore, { shown: data.ads.length, total: formatCount(data.ads_total) })}</p> : null}
            <AdList ads={data.ads} locale={locale} t={f} averages />
          </section>
        </>
      )}
    </div>
  );
}

/** The periods as chips, and for the owner and managers whose ads, as a small GET form. */
function Period({ locale, filters, days, meta, t }: { locale: Locale; filters: FigureFilters; days: number; meta: BusinessFigures["meta"]; t: Text }) {
  const people = meta.whole_team && meta.team.length > 1;
  return (
    <div className="space-y-3">
      <FilterRow label={t.period}>
        {meta.periods.map((period) => (
          <FilterLink key={period} href={figuresHref(locale, { ...filters, days: period === meta.periods[0] ? undefined : period })} current={days === period}>
            {fill(t.lastDays, { days: period })}
          </FilterLink>
        ))}
      </FilterRow>
      {people ? (
        <form action={localePath(locale, PATH)} method="get" aria-label={t.member} className="flex flex-wrap items-end gap-3">
          {filters.days ? <input type="hidden" name="days" value={filters.days} /> : null}
          <div className="min-w-56 flex-1">
            <SelectField id="figures-member" name="member" label={t.member} defaultValue={filters.member ?? ""}>
              <option value="">{t.everyone}</option>
              {meta.team.map((member) => (
                <option key={member.id} value={member.id}>
                  {`${member.name ?? t.unnamed}${member.you ? ` (${t.you})` : ""} · ${member.role_label}`}
                </option>
              ))}
            </SelectField>
          </div>
          <Button type="submit" variant="secondary">
            {t.show}
          </Button>
        </form>
      ) : null}
    </div>
  );
}

const TILES: { key: keyof FigureCounts; icon: IconName | null }[] = [
  { key: "views", icon: "eye" },
  { key: "contacts", icon: "user" },
  { key: "reveals", icon: "phone" },
  { key: "whatsapp", icon: null },
  { key: "chats", icon: "chat" },
  { key: "saves", icon: "heart" },
];

/** Each figure, large, with how it compares with as many days just before, in words. */
function Totals({ now, before, days, t }: { now: FigureCounts; before: FigureCounts; days: number; t: Text }) {
  return (
    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
      {TILES.map(({ key, icon }) => {
        const moved = change(now[key], before[key]);
        const words =
          "percent" in moved
            ? fill(moved.kind === "up" ? t.up : t.down, { percent: moved.percent, days, count: formatCount(before[key]) })
            : fill(moved.kind === "same" ? t.same : t.fresh, { days });
        return (
          <div key={key} className="rounded-xl border border-line p-3">
            <dt className="flex items-center gap-1.5 text-sm text-muted">
              {icon ? <Icon name={icon} className="size-4" /> : null}
              {t[key]}
            </dt>
            <dd className="text-2xl font-bold tabular-nums">{formatCount(now[key])}</dd>
            <dd className="text-xs text-muted">{words}</dd>
          </div>
        );
      })}
    </dl>
  );
}

/**
 * The views of each day as bars (one series, the primary colour, no legend), each with its day and
 * figures on hover, the whole read out as numbers; and a table of every day for exact figures.
 */
function DailyViews({ series, from, to, locale, t }: { series: BusinessFigures["data"]["series"]; from: string; to: string; locale: Locale; t: Text }) {
  const most = Math.max(1, ...series.map((day) => day.views));
  const width = 100 / Math.max(1, series.length);
  const height = 64;

  return (
    <section aria-labelledby="figures-chart" className="space-y-2">
      <h2 id="figures-chart" className="text-lg font-semibold">
        {t.chart}
      </h2>
      <div className="flex items-end gap-2">
        <span className="text-xs tabular-nums text-muted" aria-hidden="true">
          {formatCount(most)}
        </span>
        <svg
          role="img"
          aria-label={fill(t.chartLabel, { from: formatDate(from, locale), to: formatDate(to, locale), counts: series.map((day) => day.views).join(", ") })}
          viewBox={`0 0 100 ${height}`}
          preserveAspectRatio="none"
          className="h-24 w-full border-b border-line text-primary"
        >
          {series.map((day, index) => {
            const bar = day.views === 0 ? 0.6 : Math.max(1.5, (day.views / most) * height);
            return (
              <rect key={day.date} x={index * width + width * 0.1} y={height - bar} width={width * 0.8} height={bar} fill="currentColor" opacity={day.views === 0 ? 0.3 : 1}>
                <title>{fill(t.day, { date: formatDate(day.date, locale), views: formatCount(day.views), contacts: formatCount(day.contacts) })}</title>
              </rect>
            );
          })}
        </svg>
      </div>
      <p className="flex justify-between text-xs text-muted" aria-hidden="true">
        <span>{formatDate(from, locale)}</span>
        <span>{formatDate(to, locale)}</span>
      </p>
      <details className="text-sm">
        <summary className="inline-flex min-h-11 cursor-pointer items-center text-primary underline">{t.table}</summary>
        <table className="mt-2 w-full text-start">
          <thead>
            <tr className="text-muted">
              <th scope="col" className="py-1 text-start font-medium">
                {t.date}
              </th>
              <th scope="col" className="py-1 text-end font-medium">
                {t.views}
              </th>
              <th scope="col" className="py-1 text-end font-medium">
                {t.contacts}
              </th>
            </tr>
          </thead>
          <tbody>
            {[...series].reverse().map((day) => (
              <tr key={day.date} className="border-t border-line">
                <td className="py-1">{formatDate(day.date, locale)}</td>
                <td className="py-1 text-end tabular-nums">{formatCount(day.views)}</td>
                <td className="py-1 text-end tabular-nums">{formatCount(day.contacts)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </details>
    </section>
  );
}

/** Ads with their figures; with `averages`, beside their category's average views. */
function AdList({ ads, locale, t, averages = false }: { ads: FigureAd[]; locale: Locale; t: Text; averages?: boolean }) {
  return (
    <ul className="divide-y divide-line rounded-xl border border-line">
      {ads.map((ad) => {
        const whose = ad.seller ? (ad.seller.you ? t.yourAd : fill(t.adOf, { name: ad.seller.name ?? t.unnamed })) : null;
        return (
          <li key={ad.id} className="space-y-1 p-3">
            <p>
              {ad.shown ? (
                <Link href={adPath(locale, ad.slug, ad.id)} className="break-words font-semibold text-primary underline" lang={ad.text_lang ?? undefined}>
                  {ad.title}
                </Link>
              ) : (
                <span className="break-words font-semibold" lang={ad.text_lang ?? undefined}>
                  {ad.title}
                </span>
              )}
            </p>
            <p className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
              <span>
                <span className="text-muted">{t.views}</span> <strong className="tabular-nums">{formatCount(ad.figures.views)}</strong>
              </span>
              <span>
                <span className="text-muted">{t.contacts}</span> <strong className="tabular-nums">{formatCount(ad.figures.contacts)}</strong>
              </span>
              <span>
                <span className="text-muted">{t.saves}</span> <strong className="tabular-nums">{formatCount(ad.figures.saves)}</strong>
              </span>
            </p>
            {averages && ad.category_views !== null ? <p className="text-xs text-muted">{fill(t.average, { category: ad.category.name, views: formatCount(ad.category_views) })}</p> : null}
            <p className="text-xs text-muted">{[ad.category.name, whose].filter(Boolean).join(" · ")}</p>
          </li>
        );
      })}
    </ul>
  );
}
