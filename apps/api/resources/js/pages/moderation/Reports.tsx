import { Head, Link } from '@inertiajs/react';
import DataTable from '@/kit/DataTable';
import { linkClass } from '@/lib/catalogue';
import type { ReportTarget } from '@/lib/reports';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: string;
    target: ReportTarget;
    about: string;
    member: string;
    reasons: string[];
    reports: number;
    severe: boolean;
    first_at: string;
    url: string;
};

type Props = {
    reports: TablePage<Row>;
    query: TableQuery;
    targets: ReportTarget[];
    urls: { queue: string };
};

/**
 * Members' reports waiting for a decision (K-4-08), one row for each thing reported and the member
 * it is about: severe reasons first, then the longest waiting.
 */
export default function ModerationReports({ reports, query, targets, urls }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('moderation.reports.title')} />
            <h1 className="text-2xl font-semibold">{t('moderation.reports.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('moderation.reports.intro')}</p>
            <Link href={urls.queue} className={linkClass}>
                {t('moderation.decide.queue')}
            </Link>
            {reports.total === 0 && <p className="text-sm">{t('moderation.reports.empty')}</p>}

            <DataTable
                prop="reports"
                rowHref={(row) => row.url}
                caption={t('moderation.reports.title')}
                page={reports}
                query={query}
                defaults={{ sort: 'priority', direction: 'asc' }}
                rowKey={(row) => row.id}
                filters={[
                    {
                        key: 'target',
                        label: t('moderation.reports.filters.target'),
                        type: 'select',
                        options: targets.map((target) => ({ value: target, label: t(`moderation.reports.targets.${target}`) })),
                    },
                ]}
                columns={[
                    {
                        key: 'about',
                        label: t('moderation.reports.columns.about'),
                        sort: 'priority',
                        render: (row) => (
                            <span className="flex flex-wrap items-center gap-2">
                                {row.severe && (
                                    <span className="rounded bg-red-100 px-1.5 py-0.5 text-xs font-semibold text-red-800 dark:bg-red-950 dark:text-red-200">
                                        {t('moderation.reports.severe')}
                                    </span>
                                )}
                                <Link href={row.url} className={linkClass}>
                                    {row.about === '' ? t(`moderation.reports.targets.${row.target}`) : row.about}
                                </Link>
                            </span>
                        ),
                    },
                    { key: 'target', label: t('moderation.reports.columns.target'), render: (row) => t(`moderation.reports.targets.${row.target}`) },
                    { key: 'member', label: t('moderation.reports.columns.member') },
                    { key: 'reasons', label: t('moderation.reports.columns.reasons'), render: (row) => row.reasons.join(' · ') },
                    { key: 'reports', label: t('moderation.reports.columns.reports'), sort: 'reports' },
                    { key: 'first_at', label: t('moderation.reports.columns.first_at'), sort: 'first_at' },
                ]}
            />
        </>
    );
}
