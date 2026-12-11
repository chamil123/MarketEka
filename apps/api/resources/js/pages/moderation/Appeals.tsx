import { Head, Link } from '@inertiajs/react';
import DataTable from '@/kit/DataTable';
import { linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: number;
    title: string;
    decision: 'return' | 'remove';
    rule_code: string | null;
    decided_by: string | null;
    sent_at: string;
    url: string;
};

type Props = {
    appeals: TablePage<Row>;
    query: TableQuery;
    urls: { queue: string };
};

/** Sellers' appeals waiting for a decision, the oldest first (K-2-19, MODERATION.md §5). */
export default function ModerationAppeals({ appeals, query, urls }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('moderation.appeals.title')} />
            <h1 className="text-2xl font-semibold">{t('moderation.appeals.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('moderation.appeals.intro')}</p>
            <Link href={urls.queue} className={linkClass}>
                {t('moderation.decide.queue')}
            </Link>
            {appeals.total === 0 && <p className="text-sm">{t('moderation.appeals.empty')}</p>}

            <DataTable
                prop="appeals"
                rowHref={(row) => row.url}
                caption={t('moderation.appeals.title')}
                page={appeals}
                query={query}
                defaults={{ sort: 'sent_at', direction: 'asc' }}
                rowKey={(row) => row.id}
                columns={[
                    {
                        key: 'title',
                        label: t('moderation.appeals.columns.title'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.title}
                            </Link>
                        ),
                    },
                    { key: 'decision', label: t('moderation.appeals.columns.decision'), render: (row) => t(`moderation.outcomes.${row.decision}`) },
                    { key: 'rule_code', label: t('moderation.appeals.columns.rule'), render: (row) => row.rule_code ?? '—' },
                    { key: 'decided_by', label: t('moderation.appeals.columns.decided_by'), render: (row) => row.decided_by ?? '—' },
                    { key: 'sent_at', label: t('moderation.appeals.columns.sent_at'), sort: 'sent_at' },
                ]}
            />
        </>
    );
}
