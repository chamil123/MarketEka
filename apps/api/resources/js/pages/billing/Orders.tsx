import { Head, Link, router } from '@inertiajs/react';
import { useId, useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import DataTable from '@/kit/DataTable';
import FormDialog, { Field, fieldClass } from '@/kit/FormDialog';
import { buttonClass, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Item = { product: string; ad: { id: string; title: string } | null; starts_at: string | null; ends_at: string | null };

type Payment = {
    id: number;
    reference: string;
    method: string | null;
    amount: string;
    status: string;
    refund: string | null;
    /** what was given back so far, when some was */
    refunded: string | null;
    /** what can still be given back, in whole rupees */
    left: number;
    refund_url: string | null;
};

type Reconciliation = { status: string; started_at: string; checked: number; recovered: number; problems: { order: string; problem: string }[] };

type Row = {
    id: string;
    status: string;
    offer: string | null;
    items: Item[];
    price: string;
    total: string;
    member: { name: string | null; url: string | null } | null;
    granted_by: string | null;
    reason: string | null;
    created_at: string;
    /** a plan to be paid by bank transfer (K-6-13): its reference, the total in whole rupees, and where to record the transfer */
    bank: { reference: string; amount: number; amount_label: string; confirm_url: string | null; waiting: boolean } | null;
    payments: Payment[];
};

type Props = {
    orders: TablePage<Row>;
    query: TableQuery;
    statuses: string[];
    offers: string[];
    boosts: { code: string; name: string }[];
    grant_url: string | null;
    reconciliation: Reconciliation | null;
    /** today in market time (Y-m-d): the latest day a bank transfer can have arrived */
    today: string;
};

type Errors = Partial<Record<'listing' | 'product' | 'reason', string>>;

type BankErrors = Partial<Record<'order' | 'bank_reference' | 'amount' | 'received_on', string>>;

/**
 * Orders (K-6-02), the newest first, with their payments (K-6-03); a boost given free to a live ad
 * (K-6-01); a refund asked for on a payment (K-6-11, decided by someone else under Refunds); and
 * the latest daily check against the payment gateway (K-6-04). A plan to be paid by bank transfer
 * (K-6-13) shows its reference; an administrator records the transfer once it is on the bank
 * statement.
 */
export default function Orders({ orders, query, statuses, offers, boosts, grant_url, reconciliation, today }: Props) {
    const t = useT();
    const ids = { listing: useId(), product: useId(), reason: useId() };
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({ listing: '', product: boosts[0]?.code ?? '', reason: '' });
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [refunding, setRefunding] = useState<Payment | null>(null);
    const [refundError, setRefundError] = useState<string | undefined>();
    const [refundAmount, setRefundAmount] = useState('');
    const [amountError, setAmountError] = useState<string | undefined>();
    const amountId = useId();
    const bankIds = { reference: useId(), amount: useId(), day: useId() };
    const [banking, setBanking] = useState<Row | null>(null);
    const [bankForm, setBankForm] = useState({ bank_reference: '', amount: '', received_on: '' });
    const [bankErrors, setBankErrors] = useState<BankErrors>({});

    const recordTransfer = () => {
        if (banking?.bank?.confirm_url == null) return;
        router.post(
            banking.bank.confirm_url,
            { ...bankForm, amount: Number(bankForm.amount) },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setBanking(null),
                onError: (e) => setBankErrors(e as BankErrors),
            },
        );
    };

    const askRefund = (reason: string) => {
        if (refunding?.refund_url == null) return;
        router.post(
            refunding.refund_url,
            // A part, in whole rupees; all that is left when it is not changed.
            { payment: refunding.id, reason, amount: Number(refundAmount) === refunding.left ? null : Number(refundAmount) },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setRefunding(null),
                onError: (e) => {
                    setRefundError(e.reason);
                    setAmountError(e.amount);
                },
            },
        );
    };

    const submit = () => {
        if (grant_url === null) return;
        router.post(grant_url, form, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setOpen(false),
            onError: (e) => setErrors(e as Errors),
        });
    };

    return (
        <>
            <Head title={t('billing.orders_title')} />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold">{t('billing.orders_title')}</h1>
                    <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('billing.orders_intro')}</p>
                </div>
                {grant_url !== null && (
                    <button
                        type="button"
                        onClick={() => {
                            setForm({ listing: '', product: boosts[0]?.code ?? '', reason: '' });
                            setErrors({});
                            setOpen(true);
                        }}
                        className={buttonClass}
                    >
                        {t('billing.grant')}
                    </button>
                )}
            </div>
            <section aria-labelledby="reconcile-title" className="rounded-lg border border-slate-200 p-3 text-sm dark:border-slate-700">
                <h2 id="reconcile-title" className="font-semibold">
                    {t('billing.reconcile_title')}
                </h2>
                {reconciliation === null ? (
                    <p className="text-slate-600 dark:text-slate-400">{t('billing.reconcile_none')}</p>
                ) : (
                    <>
                        <p className="text-slate-600 dark:text-slate-400">
                            {reconciliation.status === 'failed'
                                ? t('billing.reconcile_failed', { date: reconciliation.started_at })
                                : t('billing.reconcile_line', { date: reconciliation.started_at, checked: String(reconciliation.checked), recovered: String(reconciliation.recovered) })}
                        </p>
                        {reconciliation.problems.length > 0 && (
                            <ul className="mt-1 list-disc ps-5">
                                {reconciliation.problems.map((problem, index) => (
                                    <li key={index}>
                                        <span className="font-mono text-xs">{problem.order}</span>: {t(`billing.reconcile_problems.${problem.problem}`)}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </>
                )}
            </section>
            {orders.total === 0 && <p className="text-sm">{t('billing.empty')}</p>}

            <DataTable
                prop="orders"
                caption={t('billing.orders_title')}
                page={orders}
                query={query}
                defaults={{ sort: 'created_at', direction: 'desc' }}
                rowKey={(row) => row.id}
                filters={[
                    {
                        key: 'status',
                        label: t('billing.filters.status'),
                        type: 'select',
                        allLabel: t('billing.filters.all_statuses'),
                        options: statuses.map((status) => ({ value: status, label: t(`billing.statuses.${status}`) })),
                    },
                    {
                        key: 'offer',
                        label: t('billing.filters.offer'),
                        type: 'select',
                        allLabel: t('billing.filters.all_offers'),
                        options: offers.map((offer) => ({ value: offer, label: t(`billing.offers.${offer}`) })),
                    },
                ]}
                columns={[
                    { key: 'created_at', label: t('billing.columns.created_at'), sort: 'created_at' },
                    {
                        key: 'items',
                        label: t('billing.columns.items'),
                        render: (row) => (
                            <ul className="space-y-1">
                                {row.items.map((item, index) => (
                                    <li key={index}>
                                        <span className="font-medium">{item.product}</span>
                                        {item.ad && <span className="block text-slate-600 dark:text-slate-400">{item.ad.title}</span>}
                                        {item.starts_at && (
                                            <span className="block text-xs text-slate-500">
                                                {item.ends_at ? t('billing.runs', { from: item.starts_at, to: item.ends_at }) : t('billing.at', { from: item.starts_at })}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        ),
                    },
                    {
                        key: 'member',
                        label: t('billing.columns.member'),
                        render: (row) =>
                            row.member?.url ? (
                                <Link href={row.member.url} className={linkClass}>
                                    {row.member.name ?? t('billing.unnamed')}
                                </Link>
                            ) : (
                                (row.member?.name ?? t('billing.unnamed'))
                            ),
                    },
                    {
                        key: 'total',
                        label: t('billing.columns.total'),
                        sort: 'total',
                        render: (row) => (
                            <span className="tabular-nums">
                                {row.total}
                                {row.total !== row.price && <span className="block text-xs text-slate-500 line-through">{row.price}</span>}
                            </span>
                        ),
                    },
                    {
                        key: 'status',
                        label: t('billing.columns.status'),
                        render: (row) => (
                            <span>
                                {t(`billing.statuses.${row.status}`)}
                                <span className="block text-xs text-slate-500">{t(`billing.offers.${row.offer ?? 'none'}`)}</span>
                                {row.granted_by && <span className="block text-xs text-slate-500">{t('billing.granted_by', { name: row.granted_by, reason: row.reason ?? '' })}</span>}
                                {row.bank && (
                                    <span className="block text-xs text-slate-500">
                                        {t('billing.bank.line', { reference: row.bank.reference })}
                                        {row.bank.waiting && ` · ${t('billing.bank.waiting')}`}
                                    </span>
                                )}
                                {row.bank?.confirm_url && (
                                    <button
                                        type="button"
                                        className={linkClass}
                                        onClick={() => {
                                            setBankErrors({});
                                            setBankForm({ bank_reference: '', amount: String(row.bank?.amount ?? ''), received_on: today });
                                            setBanking(row);
                                        }}
                                    >
                                        {t('billing.bank.record')}
                                    </button>
                                )}
                            </span>
                        ),
                    },
                    {
                        key: 'payments',
                        label: t('billing.payments'),
                        render: (row) => (
                            <ul className="space-y-1">
                                {row.payments.map((payment) => (
                                    <li key={payment.id}>
                                        <span className="block tabular-nums">{t('billing.payment_line', { amount: payment.amount, method: payment.method ?? '–', reference: payment.reference })}</span>
                                        <span className="block text-xs text-slate-500">
                                            {t(`billing.payment_statuses.${payment.status}`)}
                                            {payment.refund && ` · ${t(`billing.refund_statuses.${payment.refund}`)}`}
                                        </span>
                                        {payment.refunded && <span className="block text-xs text-slate-500">{t('billing.refunded_so_far', { amount: payment.refunded })}</span>}
                                        {payment.refund_url && (
                                            <button
                                                type="button"
                                                className={linkClass}
                                                onClick={() => {
                                                    setRefundError(undefined);
                                                    setAmountError(undefined);
                                                    setRefundAmount(String(payment.left));
                                                    setRefunding(payment);
                                                }}
                                            >
                                                {t('billing.ask_refund')}
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        ),
                    },
                ]}
            />

            <ConfirmDialog
                open={refunding !== null}
                title={t('billing.ask_refund_title', { amount: refunding?.amount ?? '' })}
                message={t('billing.ask_refund_message')}
                confirmLabel={t('billing.ask_refund')}
                tone="danger"
                requireReason
                processing={processing}
                error={refundError}
                onConfirm={askRefund}
                onCancel={() => setRefunding(null)}
                beforeReason={() => (
                    <Field id={amountId} label={t('billing.refund_amount')} hint={t('billing.refund_amount_hint', { max: refunding?.left ?? 0 })} error={amountError}>
                        <input
                            id={amountId}
                            type="number"
                            inputMode="numeric"
                            min={1}
                            max={refunding?.left}
                            step={1}
                            required
                            value={refundAmount}
                            onChange={(e) => setRefundAmount(e.target.value)}
                            aria-invalid={amountError ? true : undefined}
                            className={fieldClass}
                        />
                    </Field>
                )}
            />

            <FormDialog
                open={banking !== null}
                title={t('billing.bank.title', { reference: banking?.bank?.reference ?? '' })}
                intro={t('billing.bank.intro', { amount: banking?.bank?.amount_label ?? '' })}
                submitLabel={t('billing.bank.submit')}
                processing={processing}
                onSubmit={recordTransfer}
                onCancel={() => setBanking(null)}
            >
                {bankErrors.order && (
                    <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                        {bankErrors.order}
                    </p>
                )}
                <Field id={bankIds.reference} label={t('billing.bank.bank_reference')} hint={t('billing.bank.bank_reference_hint')} error={bankErrors.bank_reference}>
                    <input
                        id={bankIds.reference}
                        required
                        maxLength={64}
                        value={bankForm.bank_reference}
                        onChange={(e) => setBankForm({ ...bankForm, bank_reference: e.target.value })}
                        aria-describedby={`${bankIds.reference}-hint`}
                        aria-invalid={bankErrors.bank_reference ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field
                    id={bankIds.amount}
                    label={t('billing.bank.amount')}
                    hint={t('billing.bank.amount_hint', { amount: banking?.bank?.amount_label ?? '' })}
                    error={bankErrors.amount}
                >
                    <input
                        id={bankIds.amount}
                        type="number"
                        inputMode="numeric"
                        min={1}
                        step={1}
                        required
                        value={bankForm.amount}
                        onChange={(e) => setBankForm({ ...bankForm, amount: e.target.value })}
                        aria-describedby={`${bankIds.amount}-hint`}
                        aria-invalid={bankErrors.amount ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={bankIds.day} label={t('billing.bank.received_on')} error={bankErrors.received_on}>
                    <input
                        id={bankIds.day}
                        type="date"
                        required
                        max={today}
                        value={bankForm.received_on}
                        onChange={(e) => setBankForm({ ...bankForm, received_on: e.target.value })}
                        aria-invalid={bankErrors.received_on ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
            </FormDialog>

            <FormDialog
                open={open}
                title={t('billing.grant_title')}
                intro={t('billing.grant_help')}
                submitLabel={t('billing.give')}
                processing={processing}
                onSubmit={submit}
                onCancel={() => setOpen(false)}
            >
                <Field id={ids.listing} label={t('billing.fields.listing')} error={errors.listing}>
                    <input
                        id={ids.listing}
                        required
                        maxLength={500}
                        value={form.listing}
                        onChange={(e) => setForm({ ...form, listing: e.target.value })}
                        aria-invalid={errors.listing ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.product} label={t('billing.fields.product')} error={errors.product}>
                    <select id={ids.product} value={form.product} onChange={(e) => setForm({ ...form, product: e.target.value })} className={fieldClass}>
                        {boosts.map((boost) => (
                            <option key={boost.code} value={boost.code}>
                                {boost.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id={ids.reason} label={t('billing.fields.reason')} hint={t('billing.fields.reason_hint')} error={errors.reason}>
                    <textarea
                        id={ids.reason}
                        rows={3}
                        required
                        maxLength={2000}
                        value={form.reason}
                        onChange={(e) => setForm({ ...form, reason: e.target.value })}
                        aria-describedby={`${ids.reason}-hint`}
                        aria-invalid={errors.reason ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
            </FormDialog>
        </>
    );
}
