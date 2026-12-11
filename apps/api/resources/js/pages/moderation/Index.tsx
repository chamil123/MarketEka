import { Head, Link } from '@inertiajs/react';
import DataTable from '@/kit/DataTable';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { queueLabelKey, type ReviewQueue } from '@/lib/moderation';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: string;
    title: string;
    category: string;
    price: string | null;
    photo_count: number;
    submitted_at: string | null;
    waited: string | null;
    review_mode: 'risk_based' | 'always_manual';
    seller_kind: 'private' | 'trader';
    review_queue: ReviewQueue | null;
    risk_score: number | null;
    url: string;
};

type Props = {
    ads: TablePage<Row>;
    query: TableQuery;
    queues: ReviewQueue[];
    waiting: number;
    next: string | null;
    other: { appeals: { count: number; url: string }; checks: { count: number; url: string }; reports: { count: number; url: string } | null };
};

/**
 * Ads waiting for review in the order of work (K-2-17, K-2-19): high risk, then new sellers, then
 * the rest, and in each the longest waiting first.
 */
export default function ModerationIndex({ ads, query, queues, waiting, next, other }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('moderation.title')} />
            <h1 className="text-2xl font-semibold">{t('moderation.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('moderation.intro')}</p>

            <div className="flex flex-wrap items-center gap-3">
                <p className="font-medium">{t('moderation.waiting', { count: waiting })}</p>
                {next ? (
                    <Link href={next} className={buttonClass}>
                        {t('moderation.start')}
                    </Link>
                ) : (
                    <p className="text-sm text-slate-600 dark:text-slate-400">{t('moderation.empty')}</p>
                )}
                <Link href={other.appeals.url} className={linkClass}>
                    {t('moderation.other.appeals', { count: other.appeals.count })}
                </Link>
                <Link href={other.checks.url} className={linkClass}>
                    {t('moderation.other.checks', { count: other.checks.count })}
                </Link>
                {other.reports && (
                    <Link href={other.reports.url} className={linkClass}>
                        {t('moderation.other.reports', { count: other.reports.count })}
                    </Link>
                )}
            </div>

            <DataTable
                prop="ads"
                rowHref={(row) => row.url}
                caption={t('moderation.title')}
                page={ads}
                query={query}
                defaults={{ sort: 'priority', direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('moderation.search')}
                filters={[{ key: 'queue', label: t('moderation.filters.queue'), type: 'select', options: queues.map((queue) => ({ value: queue, label: t(queueLabelKey(queue)) })) }]}
                columns={[
                    {
                        key: 'queue',
                        label: t('moderation.columns.queue'),
                        sort: 'priority',
                        render: (row) => (
                            <span className={row.review_queue === 'standard' ? '' : 'font-medium text-red-800 dark:text-red-300'}>
                                {t(queueLabelKey(row.review_queue))}
                                {row.risk_score !== null && row.risk_score > 0 && <span className="ms-1 text-xs font-normal text-slate-600 dark:text-slate-400">({t('moderation.score', { score: row.risk_score })})</span>}
                            </span>
                        ),
                    },
                    {
                        key: 'title',
                        label: t('moderation.columns.title'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.title}
                            </Link>
                        ),
                    },
                    { key: 'category', label: t('moderation.columns.category') },
                    { key: 'price', label: t('moderation.columns.price'), sort: 'price', render: (row) => row.price ?? '—' },
                    { key: 'photo_count', label: t('moderation.columns.photos') },
                    { key: 'seller_kind', label: t('moderation.columns.seller'), render: (row) => t(`moderation.seller_kinds.${row.seller_kind}`) },
                    { key: 'submitted_at', label: t('moderation.columns.submitted_at'), sort: 'submitted_at', render: (row) => row.submitted_at ?? '—' },
                    { key: 'waited', label: t('moderation.columns.waited'), render: (row) => row.waited ?? '—' },
                ]}
            />
        </>
    );
}
