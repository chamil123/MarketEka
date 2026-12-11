import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: number;
    public_id: string;
    name: string | null;
    phone: string | null;
    kind: string;
    status: string;
    created_at: string;
    last_seen_at: string | null;
    url: string;
};

type Props = {
    members: TablePage<Row>;
    query: TableQuery;
    statuses: string[];
    kinds: string[];
};

/** Find a member (K-2-21): by a phone number however it is written, or by name, email or id. */
export default function MembersIndex({ members, query, statuses, kinds }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('members.title')} />
            <h1 className="text-2xl font-semibold">{t('members.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('members.intro')}</p>

            <DataTable
                prop="members"
                rowHref={(row) => row.url}
                caption={t('members.title')}
                page={members}
                query={query}
                defaults={{ sort: 'created_at', direction: 'desc' }}
                rowKey={(row) => row.id}
                searchLabel={t('members.search')}
                filters={[
                    { key: 'status', label: t('members.filters.status'), type: 'select', options: statuses.map((s) => ({ value: s, label: t(`members.statuses.${s}`) })) },
                    { key: 'kind', label: t('members.filters.kind'), type: 'select', options: kinds.map((k) => ({ value: k, label: t(`members.kinds.${k}`) })) },
                ]}
                columns={[
                    {
                        key: 'name',
                        label: t('members.columns.name'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.name ?? t('members.unnamed')}
                            </Link>
                        ),
                    },
                    { key: 'phone', label: t('members.columns.phone'), render: (row) => row.phone ?? '—' },
                    { key: 'kind', label: t('members.columns.kind'), render: (row) => t(`members.kinds.${row.kind}`) },
                    {
                        key: 'status',
                        label: t('members.columns.status'),
                        render: (row) => <Badge tone={statusTone(row.status)}>{t(`members.statuses.${row.status}`)}</Badge>,
                    },
                    { key: 'created_at', label: t('members.columns.created_at'), sort: 'created_at' },
                    { key: 'last_seen_at', label: t('members.columns.last_seen_at'), sort: 'last_seen_at', render: (row) => row.last_seen_at ?? '—' },
                ]}
            />
        </>
    );
}
