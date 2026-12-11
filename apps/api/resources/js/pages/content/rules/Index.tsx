import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { choices, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: number;
    code: string;
    group: string;
    group_name: string;
    title: string;
    decision: string;
    status: string;
    updated_at: string | null;
    url: string;
};

type Props = {
    rules: TablePage<Row>;
    query: TableQuery;
    groups: { value: string; label: string }[];
};

/** The posting rules' wording (K-4-21, ADM-05), in published order: each opens to change its words. */
export default function RuleTextsIndex({ rules, query, groups }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('content.rules.title')} />
            <h1 className="text-2xl font-semibold">{t('content.rules.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('content.rules.intro')}</p>

            <DataTable
                prop="rules"
                rowHref={(row) => row.url}
                caption={t('content.rules.title')}
                page={rules}
                query={query}
                defaults={{ sort: 'code', direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('content.rules.search')}
                filters={[
                    { key: 'group', label: t('content.rules.group'), type: 'select', options: groups },
                    { key: 'status', label: t('content.status'), type: 'select', options: choices(t, 'content.statuses', ['active', 'retired']) },
                ]}
                columns={[
                    { key: 'code', label: t('content.rules.code'), sort: 'code', className: 'font-mono' },
                    {
                        key: 'title',
                        label: t('content.page_title'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.title}
                            </Link>
                        ),
                    },
                    { key: 'group', label: t('content.rules.group'), render: (row) => row.group_name },
                    { key: 'decision', label: t('content.rules.decision'), render: (row) => t(`content.rules.decisions.${row.decision}`) },
                    { key: 'status', label: t('content.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`content.statuses.${row.status}`)}</Badge> },
                    { key: 'updated_at', label: t('content.updated'), sort: 'updated', render: (row) => row.updated_at ?? '—' },
                ]}
            />
        </>
    );
}
