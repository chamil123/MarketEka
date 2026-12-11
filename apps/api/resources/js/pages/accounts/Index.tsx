import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Account = {
    id: number;
    name: string;
    email: string;
    roles: string[];
    status: 'active' | 'suspended';
    totp: boolean;
    last_sign_in_at: string | null;
    can_suspend: boolean;
    suspend_url: string;
};

type Props = {
    accounts: TablePage<Account>;
    query: TableQuery;
    roles: string[];
    statuses: string[];
};

export default function AccountsIndex({ accounts, query, roles, statuses }: Props) {
    const t = useT();
    const [suspending, setSuspending] = useState<Account | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const suspend = (reason: string) => {
        if (suspending === null) return;
        router.post(
            suspending.suspend_url,
            { reason },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setSuspending(null),
                onError: (errors) => setError(errors.reason),
            },
        );
    };

    return (
        <>
            <Head title={t('ui.accounts.title')} />
            <h1 className="text-2xl font-semibold">{t('ui.accounts.title')}</h1>
            <p className="text-sm text-slate-600 dark:text-slate-400">{t('ui.accounts.create_hint')}</p>

            <DataTable
                prop="accounts"
                caption={t('ui.accounts.title')}
                page={accounts}
                query={query}
                defaults={{ sort: 'name', direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('ui.accounts.search')}
                filters={[
                    { key: 'role', label: t('ui.accounts.roles'), type: 'select', options: roles.map((r) => ({ value: r, label: t(`ui.roles.${r}`) })) },
                    { key: 'status', label: t('ui.accounts.status'), type: 'select', options: statuses.map((s) => ({ value: s, label: t(`ui.statuses.${s}`) })) },
                ]}
                columns={[
                    { key: 'name', label: t('ui.accounts.name'), sort: 'name', className: 'font-medium' },
                    { key: 'email', label: t('ui.accounts.email'), sort: 'email' },
                    { key: 'roles', label: t('ui.accounts.roles'), render: (row) => row.roles.map((r) => t(`ui.roles.${r}`)).join(', ') },
                    { key: 'status', label: t('ui.accounts.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`ui.statuses.${row.status}`)}</Badge> },
                    { key: 'totp', label: t('ui.accounts.totp'), render: (row) => (row.totp ? t('ui.accounts.totp_on') : t('ui.accounts.totp_off')) },
                    { key: 'last_sign_in_at', label: t('ui.accounts.last_sign_in'), sort: 'last_sign_in_at', render: (row) => row.last_sign_in_at ?? t('ui.accounts.never') },
                    {
                        key: 'actions',
                        label: t('ui.accounts.actions'),
                        render: (row) =>
                            row.can_suspend ? (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setError(undefined);
                                        setSuspending(row);
                                    }}
                                    className="rounded-lg border border-red-300 px-2 py-1 text-sm text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-950"
                                >
                                    {t('ui.accounts.suspend')}
                                </button>
                            ) : null,
                    },
                ]}
            />

            <ConfirmDialog
                open={suspending !== null}
                title={t('ui.accounts.suspend_title', { name: suspending?.name ?? '' })}
                message={t('ui.accounts.suspend_message', { name: suspending?.name ?? '' })}
                confirmLabel={t('ui.accounts.suspend')}
                tone="danger"
                requireReason
                processing={processing}
                error={error}
                onConfirm={suspend}
                onCancel={() => setSuspending(null)}
            />
        </>
    );
}
