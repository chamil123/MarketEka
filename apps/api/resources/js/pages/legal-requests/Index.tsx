import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { heldClass } from '@/lib/legalRequests';
import { overdueClass } from '@/lib/privacy';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

export type Kind = 'disclosure' | 'takedown' | 'preservation';
export type Status = 'open' | 'answered' | 'refused';

export type LegalRequestRow = {
    id: string;
    kind: Kind;
    authority: string;
    reference: string;
    status: Status;
    received_at: string;
    due_at: string;
    overdue: boolean;
    hold_until: string | null;
    held: boolean;
    url: string;
};

type Props = {
    requests: TablePage<LegalRequestRow & { targets: number }>;
    query: TableQuery;
    statuses: Status[];
    kinds: Kind[];
    hours: Record<Kind, number>;
    urls: { create: string; takedowns: string };
};

/**
 * Requests from the police, a court or another authority (K-4-20, TRS-12): open ones first by due
 * date, the overdue marked, and whether what each names is still held. Only the super
 * administrator sees them.
 */
export default function LegalRequests({ requests, query, statuses, kinds, hours, urls }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('legal_requests.title')} />
            <h1 className="text-2xl font-semibold">{t('legal_requests.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('legal_requests.intro', hours)}</p>
            <div className="flex flex-wrap items-center gap-4">
                <Link href={urls.create} className={buttonClass}>
                    {t('legal_requests.new')}
                </Link>
                <Link href={urls.takedowns} className={linkClass}>
                    {t('legal_requests.takedowns.title')}
                </Link>
            </div>

            {requests.total === 0 && <p className="text-sm">{t('legal_requests.empty')}</p>}
            <DataTable
                prop="requests"
                rowHref={(row) => row.url}
                caption={t('legal_requests.title')}
                page={requests}
                query={query}
                defaults={{ sort: 'due_at', direction: 'asc' }}
                rowKey={(row) => row.id}
                filters={[
                    { key: 'status', label: t('legal_requests.filters.status'), type: 'select', options: statuses.map((status) => ({ value: status, label: t(`legal_requests.statuses.${status}`) })) },
                    { key: 'kind', label: t('legal_requests.filters.kind'), type: 'select', options: kinds.map((kind) => ({ value: kind, label: t(`legal_requests.kinds.${kind}`) })) },
                ]}
                columns={[
                    {
                        key: 'reference',
                        label: t('legal_requests.columns.reference'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.reference}
                            </Link>
                        ),
                    },
                    { key: 'authority', label: t('legal_requests.columns.authority') },
                    { key: 'kind', label: t('legal_requests.columns.kind'), render: (row) => t(`legal_requests.kinds.${row.kind}`) },
                    {
                        key: 'status',
                        label: t('legal_requests.columns.status'),
                        render: (row) => (
                            <div className="flex flex-wrap items-center gap-1.5">
                                <Badge tone={statusTone(row.status)}>{t(`legal_requests.statuses.${row.status}`)}</Badge>
                                {row.overdue && <span className={overdueClass}>{t('legal_requests.overdue')}</span>}
                            </div>
                        ),
                    },
                    { key: 'received_at', label: t('legal_requests.columns.received_at'), sort: 'received_at' },
                    { key: 'due_at', label: t('legal_requests.columns.due_at'), sort: 'due_at' },
                    {
                        key: 'hold_until',
                        label: t('legal_requests.columns.hold_until'),
                        render: (row) => (row.held ? <span className={heldClass}>{row.hold_until}</span> : '—'),
                    },
                    { key: 'targets', label: t('legal_requests.columns.targets') },
                ]}
            />
        </>
    );
}
