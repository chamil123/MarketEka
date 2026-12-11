import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import DataTable from '@/kit/DataTable';
import { buttonClass, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: string;
    order: string;
    payment: string;
    amount: string;
    status: string;
    reason: string;
    /** staff, or not_delivered: given back by the fair-delivery rule (K-6-08), asked for by no one */
    cause: string;
    requested_by: string | null;
    decided_by: string | null;
    decision_reason: string | null;
    gateway_message: string | null;
    created_at: string;
    decided_at: string | null;
    approve_url: string | null;
    reject_url: string | null;
};

type Props = {
    refunds: TablePage<Row>;
    query: TableQuery;
    statuses: string[];
};

type Deciding = { row: Row; action: 'approve' | 'reject' };

/**
 * Refunds (K-6-11), the newest first. Two people: the staff member who asked never decides; an
 * administrator approves (the gateway is asked at once to give the amount back: all that was left
 * of the payment, or a part) or rejects, with a reason. Refunds by the fair-delivery rule (K-6-08)
 * were asked for by no one and are shown as such. Every step is audited.
 */
export default function Refunds({ refunds, query, statuses }: Props) {
    const t = useT();
    const [deciding, setDeciding] = useState<Deciding | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const decide = (reason: string) => {
        const url = deciding?.action === 'approve' ? deciding.row.approve_url : deciding?.row.reject_url;
        if (url == null) return;
        router.post(
            url,
            { reason },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setDeciding(null),
                onError: (e) => setError(e.reason),
            },
        );
    };

    const open = (row: Row, action: Deciding['action']) => {
        setError(undefined);
        setDeciding({ row, action });
    };

    return (
        <>
            <Head title={t('billing.refunds_title')} />
            <div className="space-y-1">
                <h1 className="text-2xl font-semibold">{t('billing.refunds_title')}</h1>
                <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('billing.refunds_intro')}</p>
            </div>
            {refunds.total === 0 && <p className="text-sm">{t('billing.refunds_empty')}</p>}

            <DataTable
                prop="refunds"
                caption={t('billing.refunds_title')}
                page={refunds}
                query={query}
                defaults={{ sort: 'created_at', direction: 'desc' }}
                rowKey={(row) => row.id}
                filters={[
                    {
                        key: 'status',
                        label: t('billing.filters.status'),
                        type: 'select',
                        allLabel: t('billing.filters.all_statuses'),
                        options: statuses.map((status) => ({ value: status, label: t(`billing.refund_statuses.${status}`) })),
                    },
                ]}
                columns={[
                    {
                        key: 'created_at',
                        label: t('billing.refund_columns.created_at'),
                        sort: 'created_at',
                        render: (row) => (
                            <span>
                                {row.created_at}
                                {row.requested_by && <span className="block text-xs text-slate-500">{t('billing.asked_by', { name: row.requested_by })}</span>}
                                {row.cause === 'not_delivered' && <span className="block text-xs text-slate-500">{t('billing.fair_delivery_refund')}</span>}
                            </span>
                        ),
                    },
                    {
                        key: 'order',
                        label: t('billing.refund_columns.order'),
                        render: (row) => (
                            <span className="font-mono text-xs">
                                {row.order}
                                <span className="block">{row.payment}</span>
                            </span>
                        ),
                    },
                    { key: 'amount', label: t('billing.refund_columns.amount'), render: (row) => <span className="tabular-nums">{row.amount}</span> },
                    { key: 'reason', label: t('billing.refund_columns.reason'), render: (row) => <span className="whitespace-pre-line">{row.reason}</span> },
                    {
                        key: 'status',
                        label: t('billing.refund_columns.status'),
                        render: (row) => (
                            <div className="space-y-1">
                                <span className="block">{t(`billing.refund_statuses.${row.status}`)}</span>
                                {row.decided_by && (
                                    <span className="block text-xs text-slate-500">{t('billing.decided_by', { name: row.decided_by, reason: row.decision_reason ?? '' })}</span>
                                )}
                                {row.gateway_message && <span className="block text-xs text-slate-500">{row.gateway_message}</span>}
                                <div className="flex flex-wrap gap-2">
                                    {row.approve_url && (
                                        <button type="button" className={buttonClass} onClick={() => open(row, 'approve')}>
                                            {t('billing.approve')}
                                        </button>
                                    )}
                                    {row.reject_url && (
                                        <button type="button" className={linkClass} onClick={() => open(row, 'reject')}>
                                            {t('billing.reject')}
                                        </button>
                                    )}
                                </div>
                            </div>
                        ),
                    },
                ]}
            />

            <ConfirmDialog
                open={deciding !== null}
                title={deciding?.action === 'approve' ? t('billing.approve_title', { amount: deciding.row.amount }) : t('billing.reject_title')}
                message={deciding?.action === 'approve' ? t('billing.approve_message') : t('billing.reject_message')}
                confirmLabel={deciding?.action === 'approve' ? t('billing.approve') : t('billing.reject')}
                tone="danger"
                requireReason
                processing={processing}
                error={error}
                onConfirm={decide}
                onCancel={() => setDeciding(null)}
            />
        </>
    );
}
