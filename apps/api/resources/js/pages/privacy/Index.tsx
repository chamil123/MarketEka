import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { heldClass } from '@/lib/legalRequests';
import { overdueClass } from '@/lib/privacy';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Type = 'export' | 'deletion';
type Status = 'open' | 'done';

export type DataRequestRow = {
    id: string;
    type: Type;
    status: Status;
    overdue: boolean;
    /** A closed account a legal hold keeps: erased when the hold ends (K-4-20). */
    held: boolean;
    source: 'member' | 'staff';
    member: string | null;
    member_name: string | null;
    member_url: string | null;
    created_at: string;
    due_at: string;
    url: string;
};

type Props = {
    requests: TablePage<DataRequestRow>;
    query: TableQuery;
    statuses: Status[];
    types: Type[];
    erase_days: number;
    urls: { store: string; members: string };
};

const panel = 'space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';

/**
 * The data-request tracker (K-4-18): copies of members' data and closed accounts, open ones first by
 * due date (a month to answer). A request that came by email or letter is entered here, with how it
 * came; nothing here shows a member's data.
 */
export default function DataRequests({ requests, query, statuses, types, erase_days, urls }: Props) {
    const t = useT();
    const [member, setMember] = useState('');
    const [open, setOpen] = useState<Type | null>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<{ member?: string; reason?: string; type?: string }>({});

    const submit = (type: Type, reason: string) =>
        router.post(
            urls.store,
            { member: member.trim(), type, reason },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setOpen(null),
                onError: (e) => {
                    setErrors(e);
                    if (e.member || e.type) setOpen(null);
                },
            },
        );

    return (
        <>
            <Head title={t('privacy.title')} />
            <h1 className="text-2xl font-semibold">{t('privacy.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('privacy.intro', { days: erase_days })}</p>

            <section className={panel}>
                <h2 className="font-semibold">{t('privacy.new.title')}</h2>
                <p className="max-w-3xl text-sm">
                    {t('privacy.new.help')}{' '}
                    <Link href={urls.members} className={linkClass}>
                        {t('privacy.new.find')}
                    </Link>
                </p>
                <label className="block max-w-md space-y-1 text-sm">
                    <span className="font-medium">{t('privacy.new.member')}</span>
                    <input
                        value={member}
                        onChange={(event) => setMember(event.target.value)}
                        maxLength={26}
                        className="w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none font-mono dark:border-slate-700 dark:bg-slate-950"
                        aria-invalid={errors.member ? true : undefined}
                        aria-describedby={errors.member ? 'member-error' : undefined}
                    />
                    {errors.member && (
                        <span id="member-error" className="text-red-700 dark:text-red-400">
                            {errors.member}
                        </span>
                    )}
                </label>
                <div className="flex flex-wrap gap-2">
                    <button type="button" className={buttonClass} disabled={member.trim() === ''} onClick={() => setOpen('export')}>
                        {t('privacy.new.export')}
                    </button>
                    <button
                        type="button"
                        className="rounded-lg bg-red-700 px-3.5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-800 disabled:opacity-50"
                        disabled={member.trim() === ''}
                        onClick={() => setOpen('deletion')}
                    >
                        {t('privacy.new.deletion')}
                    </button>
                </div>
            </section>

            {requests.total === 0 && <p className="text-sm">{t('privacy.empty')}</p>}
            <DataTable
                prop="requests"
                rowHref={(row) => row.url}
                caption={t('privacy.title')}
                page={requests}
                query={query}
                defaults={{ sort: 'due_at', direction: 'asc' }}
                rowKey={(row) => row.id}
                filters={[
                    { key: 'status', label: t('privacy.filters.status'), type: 'select', options: statuses.map((status) => ({ value: status, label: t(`privacy.statuses.${status}`) })) },
                    { key: 'type', label: t('privacy.filters.type'), type: 'select', options: types.map((type) => ({ value: type, label: t(`privacy.types.${type}`) })) },
                ]}
                columns={[
                    {
                        key: 'type',
                        label: t('privacy.columns.type'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {t(`privacy.types.${row.type}`)}
                            </Link>
                        ),
                    },
                    {
                        key: 'member',
                        label: t('privacy.columns.member'),
                        render: (row) =>
                            row.member_url ? (
                                <Link href={row.member_url} className={linkClass}>
                                    {row.member_name ?? t('privacy.no_name')}
                                </Link>
                            ) : (
                                '—'
                            ),
                    },
                    {
                        key: 'status',
                        label: t('privacy.columns.status'),
                        render: (row) => (
                            <div className="flex flex-wrap items-center gap-1.5">
                                <Badge tone={statusTone(row.status)}>{t(`privacy.statuses.${row.status}`)}</Badge>
                                {row.overdue && <span className={overdueClass}>{t('privacy.overdue')}</span>}
                                {row.held && <span className={`ms-2 ${heldClass}`}>{t('privacy.held')}</span>}
                            </div>
                        ),
                    },
                    { key: 'source', label: t('privacy.columns.source'), render: (row) => t(`privacy.sources.${row.source}`) },
                    { key: 'created_at', label: t('privacy.columns.created_at'), sort: 'created_at' },
                    { key: 'due_at', label: t('privacy.columns.due_at'), sort: 'due_at' },
                ]}
            />

            {(['export', 'deletion'] as const).map((type) => (
                <ConfirmDialog
                    key={type}
                    open={open === type}
                    title={t(`privacy.new.${type}_title`)}
                    message={t(`privacy.new.${type}_message`, { days: erase_days })}
                    confirmLabel={t(`privacy.new.${type}`)}
                    tone={type === 'deletion' ? 'danger' : 'default'}
                    requireReason
                    processing={processing}
                    error={errors.reason}
                    onConfirm={(reason) => submit(type, reason)}
                    onCancel={() => setOpen(null)}
                />
            ))}
        </>
    );
}
