import { Head, Link } from '@inertiajs/react';
import DataTable from '@/kit/DataTable';
import { linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Kind = 'second_review' | 'sample';

type Row = {
    id: number;
    kind: Kind;
    title: string;
    rule_code: string | null;
    decided_by: string | null;
    created_at: string;
    url: string;
};

type Props = {
    checks: TablePage<Row>;
    query: TableQuery;
    kinds: Kind[];
    urls: { queue: string };
};

/** Second looks waiting, the oldest first (K-2-19): severe removals and sampled approvals by the rules. */
export default function ModerationChecks({ checks, query, kinds, urls }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('moderation.checks.title')} />
            <h1 className="text-2xl font-semibold">{t('moderation.checks.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('moderation.checks.intro')}</p>
            <Link href={urls.queue} className={linkClass}>
                {t('moderation.decide.queue')}
            </Link>
            {checks.total === 0 && <p className="text-sm">{t('moderation.checks.empty')}</p>}

            <DataTable
                prop="checks"
                rowHref={(row) => row.url}
                caption={t('moderation.checks.title')}
                page={checks}
                query={query}
                defaults={{ sort: 'created_at', direction: 'asc' }}
                rowKey={(row) => row.id}
                filters={[{ key: 'kind', label: t('moderation.checks.filters.kind'), type: 'select', options: kinds.map((kind) => ({ value: kind, label: t(`moderation.checks.kinds.${kind}`) })) }]}
                columns={[
                    { key: 'kind', label: t('moderation.checks.columns.kind'), render: (row) => t(`moderation.checks.kinds.${row.kind}`) },
                    {
                        key: 'title',
                        label: t('moderation.checks.columns.title'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.title}
                            </Link>
                        ),
                    },
                    { key: 'rule_code', label: t('moderation.checks.columns.rule'), render: (row) => row.rule_code ?? '—' },
                    { key: 'decided_by', label: t('moderation.checks.columns.decided_by'), render: (row) => row.decided_by ?? '—' },
                    { key: 'created_at', label: t('moderation.checks.columns.created_at'), sort: 'created_at' },
                ]}
            />
        </>
    );
}
