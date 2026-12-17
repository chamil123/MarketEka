import { Head, Link } from '@inertiajs/react';
import DataTable from '@/kit/DataTable';
import { linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Status = 'pending' | 'approved' | 'rejected' | 'revoked' | 'withdrawn';

type Row = {
    id: string;
    name: string;
    document: string;
    photos: number;
    status: Status;
    submitted_at: string;
    reviewed_at: string | null;
    url: string;
};

type Props = {
    /** Businesses' papers, or members' identity papers (K-5-10): the same page with its own words. */
    kind: 'business' | 'identity';
    verifications: TablePage<Row>;
    query: TableQuery;
    statuses: Status[];
    waiting: string;
};

/** Businesses' papers (K-5-01): those waiting unless another status is chosen, the oldest first. */
export default function BusinessesIndex({ kind, verifications, query, statuses, waiting }: Props) {
    const t = useT();
    const ns = kind === 'identity' ? 'identity_checks' : 'businesses';

    return (
        <>
            <Head title={t(`${ns}.title`)} />
            <h1 className="text-2xl font-semibold">{t(`${ns}.title`)}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t(`${ns}.intro`)}</p>
            <p className="text-sm font-medium">{waiting}</p>
            {verifications.total === 0 && <p className="text-sm">{t(`${ns}.empty`)}</p>}

            <DataTable
                prop="verifications"
                rowHref={(row) => row.url}
                caption={t(`${ns}.title`)}
                page={verifications}
                query={query}
                defaults={{ sort: 'submitted_at', direction: 'asc' }}
                rowKey={(row) => row.id}
                filters={[
                    {
                        key: 'status',
                        label: t(`${ns}.filters.status`),
                        type: 'select',
                        allLabel: t(`${ns}.statuses.pending`),
                        options: statuses.filter((status) => status !== 'pending').map((status) => ({ value: status, label: t(`${ns}.statuses.${status}`) })),
                    },
                ]}
                columns={[
                    {
                        key: 'name',
                        label: t(`${ns}.columns.name`),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.name}
                            </Link>
                        ),
                    },
                    { key: 'document', label: t(`${ns}.columns.document`) },
                    { key: 'photos', label: t(`${ns}.columns.photos`), render: (row) => String(row.photos) },
                    { key: 'status', label: t(`${ns}.columns.status`), render: (row) => t(`${ns}.statuses.${row.status}`) },
                    { key: 'submitted_at', label: t(`${ns}.columns.submitted_at`), sort: 'submitted_at' },
                    { key: 'reviewed_at', label: t(`${ns}.columns.reviewed_at`), sort: 'reviewed_at', render: (row) => row.reviewed_at ?? '—' },
                ]}
            />
        </>
    );
}
