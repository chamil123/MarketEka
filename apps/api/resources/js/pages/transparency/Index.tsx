import { Head, Link, usePage } from '@inertiajs/react';
import { formatValue } from '@/lib/health';
import { useT } from '@/lib/useT';

type Row = { key: string; label: string; value: number | null; kind: 'count' | 'share' };

type Props = {
    year: number;
    years: { year: number; url: string }[];
    from: string;
    to: string;
    /** the year is not over: the figures still grow */
    partial: boolean;
    sections: { key: string; title: string; rows: Row[] }[];
    rules: { code: string; title: string; returned: number; removed: number }[];
};

/**
 * The figures for the transparency note (K-5-19, TRS-13): what moderation did in a calendar year,
 * as counts. Tables, so the figures can be read out and copied; nobody is named.
 */
export default function TransparencyIndex({ year, years, from, to, partial, sections, rules }: Props) {
    const t = useT();
    const { app } = usePage().props;
    const count = (value: number) => formatValue(value, 'count', app.locale, t);
    const empty = sections.every((section) => section.rows.every((row) => row.kind === 'share' || row.value === 0));
    const cell = 'border-b border-slate-200 px-3 py-2 text-start dark:border-slate-800';

    return (
        <>
            <Head title={t('transparency.title')} />
            <h1 className="text-2xl font-semibold">{t('transparency.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('transparency.intro')}</p>

            <nav aria-label={t('transparency.title')} className="flex flex-wrap gap-2">
                {years.map((item) => (
                    <Link
                        key={item.year}
                        href={item.url}
                        aria-current={item.year === year ? 'page' : undefined}
                        className="rounded-lg border border-slate-300 px-3 py-1.5 text-sm aria-[current=page]:border-brand-600 aria-[current=page]:bg-brand-600 aria-[current=page]:text-white dark:border-slate-700"
                    >
                        {t('transparency.year', { year: String(item.year) })}
                    </Link>
                ))}
            </nav>
            <p className="text-sm text-slate-600 dark:text-slate-400">{t('transparency.range', { from, to })}</p>
            {partial && (
                <p role="status" className="max-w-3xl rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-200">
                    {t('transparency.partial')}
                </p>
            )}
            {empty && <p className="text-sm">{t('transparency.none')}</p>}

            {sections.map((section) => (
                <section key={section.key} aria-labelledby={`transparency-${section.key}`} className="max-w-3xl space-y-2">
                    <h2 id={`transparency-${section.key}`} className="text-lg font-semibold">
                        {section.title}
                    </h2>
                    <table className="w-full text-sm">
                        <caption className="sr-only">{section.title}</caption>
                        <thead>
                            <tr>
                                <th scope="col" className={`${cell} font-medium text-slate-600 dark:text-slate-400`}>
                                    {t('transparency.columns.figure')}
                                </th>
                                <th scope="col" className={`${cell} w-40 text-end font-medium text-slate-600 dark:text-slate-400`}>
                                    {t('transparency.columns.count')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {section.rows.map((row) => (
                                <tr key={row.key}>
                                    <th scope="row" className={`${cell} font-normal`}>
                                        {row.label}
                                    </th>
                                    <td className={`${cell} text-end tabular-nums`}>
                                        {row.value === null ? t('transparency.no_share') : formatValue(row.value, row.kind, app.locale, t)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>
            ))}

            <section aria-labelledby="transparency-rules" className="max-w-3xl space-y-2">
                <h2 id="transparency-rules" className="text-lg font-semibold">
                    {t('transparency.rules_title')}
                </h2>
                <p className="text-sm text-slate-600 dark:text-slate-400">{t('transparency.rules_intro')}</p>
                {rules.length === 0 ? (
                    <p className="text-sm">{t('transparency.rules_none')}</p>
                ) : (
                    <table className="w-full text-sm">
                        <caption className="sr-only">{t('transparency.rules_title')}</caption>
                        <thead>
                            <tr>
                                <th scope="col" className={`${cell} font-medium text-slate-600 dark:text-slate-400`}>
                                    {t('transparency.columns.rule')}
                                </th>
                                <th scope="col" className={`${cell} w-40 text-end font-medium text-slate-600 dark:text-slate-400`}>
                                    {t('transparency.columns.returned')}
                                </th>
                                <th scope="col" className={`${cell} w-32 text-end font-medium text-slate-600 dark:text-slate-400`}>
                                    {t('transparency.columns.removed')}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {rules.map((rule) => (
                                <tr key={rule.code}>
                                    <th scope="row" className={`${cell} font-normal`}>
                                        <span className="font-mono text-xs">{rule.code}</span> {rule.title}
                                    </th>
                                    <td className={`${cell} text-end tabular-nums`}>{count(rule.returned)}</td>
                                    <td className={`${cell} text-end tabular-nums`}>{count(rule.removed)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </section>
        </>
    );
}
