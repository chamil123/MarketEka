import { Head, Link, usePage } from '@inertiajs/react';
import { type Figure, formatValue, targetText, trend } from '@/lib/health';
import { useT } from '@/lib/useT';

type Props = {
    period: string;
    periods: { key: string; url: string }[];
    sections: { key: string; title: string; figures: Figure[] }[];
    from: string;
    to: string;
};

const trendClass = {
    better: 'text-emerald-700 dark:text-emerald-400',
    worse: 'text-red-700 dark:text-red-400',
    same: 'text-slate-600 dark:text-slate-400',
} as const;

/**
 * The marketplace's health (K-4-22, ADM-08): each figure over the period, beside the period before
 * it, and against 08 §2's target where there is one. Words, not colour alone, say better or worse.
 */
export default function HealthIndex({ period, periods, sections, from, to }: Props) {
    const t = useT();
    const { app } = usePage().props;
    const locale = app.locale;

    return (
        <>
            <Head title={t('health.title')} />
            <h1 className="text-2xl font-semibold">{t('health.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('health.intro')}</p>

            <nav aria-label={t('health.title')} className="flex flex-wrap gap-2">
                {periods.map((item) => (
                    <Link
                        key={item.key}
                        href={item.url}
                        aria-current={item.key === period ? 'page' : undefined}
                        className="rounded-lg border border-slate-300 px-3 py-1.5 text-sm aria-[current=page]:border-brand-600 aria-[current=page]:bg-brand-600 aria-[current=page]:text-white dark:border-slate-700"
                    >
                        {t(`health.periods.${item.key}`)}
                    </Link>
                ))}
            </nav>
            <p className="text-sm text-slate-600 dark:text-slate-400">{t('health.range', { from, to })}</p>

            {sections.map((section) => (
                <section key={section.key} aria-labelledby={`health-${section.key}`} className="space-y-2">
                    <h2 id={`health-${section.key}`} className="text-lg font-semibold">
                        {section.title}
                    </h2>
                    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {section.figures.map((figure) => {
                            const moved = trend(figure);
                            const target = targetText(figure, locale, t);

                            return (
                                <li key={figure.key} className="space-y-1 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                                    <p className="text-sm text-slate-600 dark:text-slate-400">{figure.label}</p>
                                    <p className="text-2xl font-semibold tabular-nums">
                                        {figure.value === null ? <span className="text-base font-normal">{t('health.no_data')}</span> : formatValue(figure.value, figure.kind, locale, t)}
                                    </p>
                                    {figure.now ? (
                                        <p className="text-xs font-medium tracking-wide text-slate-500 uppercase">{t('health.now')}</p>
                                    ) : (
                                        <p className={`text-sm ${moved ? trendClass[moved] : 'text-slate-600 dark:text-slate-400'}`}>
                                            {t('health.before', { value: formatValue(figure.previous, figure.kind, locale, t) })}
                                            {moved === 'better' && ` · ${t('health.better')}`}
                                            {moved === 'worse' && ` · ${t('health.worse')}`}
                                        </p>
                                    )}
                                    {target && (
                                        <p className="text-sm">
                                            {target}
                                            {figure.met === true && <span className="ms-2 rounded bg-emerald-100 px-1.5 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">{t('health.met')}</span>}
                                            {figure.met === false && <span className="ms-2 rounded bg-red-100 px-1.5 text-red-800 dark:bg-red-950 dark:text-red-300">{t('health.missed')}</span>}
                                        </p>
                                    )}
                                    {figure.help && <p className="text-xs text-slate-500">{figure.help}</p>}
                                </li>
                            );
                        })}
                    </ul>
                </section>
            ))}
        </>
    );
}
