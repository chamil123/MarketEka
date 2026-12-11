import { Head, router } from '@inertiajs/react';
import { useId, useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import DataTable from '@/kit/DataTable';
import FormDialog, { Field, fieldClass } from '@/kit/FormDialog';
import { buttonClass, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: number;
    code: string;
    discount: string;
    products: string[] | null;
    starts_at: string;
    ends_at: string | null;
    uses: number;
    max_uses: number | null;
    per_member: number;
    note: string;
    by: string | null;
    state: 'open' | 'upcoming' | 'ended' | 'stopped';
    stop_url: string | null;
};

type Props = {
    codes: TablePage<Row>;
    query: TableQuery;
    states: string[];
    products: { code: string; name: string }[];
    today: string;
    store_url: string;
};

type Form = {
    code: string;
    kind: 'percent' | 'amount';
    value: string;
    products: string[];
    starts_on: string;
    ends_on: string;
    max_uses: string;
    per_member: string;
    note: string;
    reason: string;
};

type Errors = Partial<Record<keyof Form | 'discount', string>>;

/**
 * Promo codes (K-6-10): codes members type at checkout for money off. Terms never change once
 * published; a code is stopped with a reason, and a new one published instead. Both are audited.
 */
export default function Promos({ codes, query, states, products, today, store_url }: Props) {
    const t = useT();
    const ids = {
        code: useId(),
        kind: useId(),
        value: useId(),
        products: useId(),
        starts: useId(),
        ends: useId(),
        max: useId(),
        per: useId(),
        note: useId(),
        reason: useId(),
    };
    const blank: Form = { code: '', kind: 'percent', value: '', products: [], starts_on: today, ends_on: '', max_uses: '', per_member: '1', note: '', reason: '' };
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState<Form>(blank);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [stopping, setStopping] = useState<Row | null>(null);
    const [stopError, setStopError] = useState<string | undefined>();

    const submit = () =>
        router.post(
            store_url,
            {
                ...form,
                value: form.value === '' ? null : Number(form.value),
                ends_on: form.ends_on === '' ? null : form.ends_on,
                max_uses: form.max_uses === '' ? null : Number(form.max_uses),
                per_member: Number(form.per_member),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setOpen(false),
                onError: (e) => setErrors(e as Errors),
            },
        );

    const stop = (reason: string) => {
        if (stopping?.stop_url == null) return;
        router.post(
            stopping.stop_url,
            { reason },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setStopping(null),
                onError: (e) => setStopError(e.reason),
            },
        );
    };

    const toggle = (code: string) =>
        setForm({ ...form, products: form.products.includes(code) ? form.products.filter((c) => c !== code) : [...form.products, code] });

    return (
        <>
            <Head title={t('billing.promos_title')} />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold">{t('billing.promos_title')}</h1>
                    <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('billing.promos_intro')}</p>
                </div>
                <button
                    type="button"
                    onClick={() => {
                        setForm(blank);
                        setErrors({});
                        setOpen(true);
                    }}
                    className={buttonClass}
                >
                    {t('billing.new_promo')}
                </button>
            </div>
            {codes.total === 0 && <p className="text-sm">{t('billing.promos_empty')}</p>}

            <DataTable
                prop="codes"
                caption={t('billing.promos_title')}
                page={codes}
                query={query}
                defaults={{ sort: 'created_at', direction: 'desc' }}
                rowKey={(row) => String(row.id)}
                filters={[
                    {
                        key: 'state',
                        label: t('billing.filters.state'),
                        type: 'select',
                        allLabel: t('billing.filters.all_states'),
                        options: states.map((state) => ({ value: state, label: t(`billing.promo_states.${state}`) })),
                    },
                ]}
                columns={[
                    {
                        key: 'code',
                        label: t('billing.promo_columns.code'),
                        sort: 'code',
                        render: (row) => (
                            <span>
                                <span className="font-mono font-semibold">{row.code}</span>
                                <span className="block text-xs text-slate-500">{row.note}</span>
                                {row.by && <span className="block text-xs text-slate-500">{row.by}</span>}
                            </span>
                        ),
                    },
                    { key: 'discount', label: t('billing.promo_columns.discount'), render: (row) => <span className="tabular-nums">{row.discount}</span> },
                    {
                        key: 'products',
                        label: t('billing.promo_columns.products'),
                        render: (row) => (row.products === null ? t('billing.every_product') : row.products.join(', ')),
                    },
                    {
                        key: 'dates',
                        label: t('billing.promo_columns.dates'),
                        render: (row) =>
                            row.ends_at ? t('billing.promo_dates', { from: row.starts_at, to: row.ends_at }) : t('billing.promo_open_ended', { from: row.starts_at }),
                    },
                    {
                        key: 'uses',
                        label: t('billing.promo_columns.uses'),
                        render: (row) => (
                            <span className="tabular-nums">
                                {row.max_uses === null ? t('billing.promo_uses_open', { uses: row.uses }) : t('billing.promo_uses', { uses: row.uses, max: row.max_uses })}
                                <span className="block text-xs text-slate-500">{t('billing.promo_per_member', { n: row.per_member })}</span>
                            </span>
                        ),
                    },
                    {
                        key: 'state',
                        label: t('billing.promo_columns.state'),
                        render: (row) => (
                            <span>
                                {t(`billing.promo_states.${row.state}`)}
                                {row.stop_url !== null && (
                                    <button
                                        type="button"
                                        className={`${linkClass} block text-sm`}
                                        onClick={() => {
                                            setStopError(undefined);
                                            setStopping(row);
                                        }}
                                    >
                                        {t('billing.stop')}
                                    </button>
                                )}
                            </span>
                        ),
                    },
                ]}
            />

            <FormDialog
                open={open}
                title={t('billing.new_promo')}
                intro={t('billing.new_promo_help')}
                submitLabel={t('billing.publish')}
                processing={processing}
                onSubmit={submit}
                onCancel={() => setOpen(false)}
            >
                <Field id={ids.code} label={t('billing.promo_fields.code')} hint={t('billing.promo_fields.code_hint')} error={errors.code}>
                    <input
                        id={ids.code}
                        required
                        maxLength={24}
                        autoCapitalize="characters"
                        value={form.code}
                        onChange={(e) => setForm({ ...form, code: e.target.value.toUpperCase() })}
                        aria-describedby={`${ids.code}-hint`}
                        aria-invalid={errors.code ? true : undefined}
                        className={`${fieldClass} font-mono`}
                    />
                </Field>
                <Field id={ids.kind} label={t('billing.promo_fields.kind')} error={errors.discount}>
                    <select id={ids.kind} value={form.kind} onChange={(e) => setForm({ ...form, kind: e.target.value as Form['kind'] })} className={fieldClass}>
                        <option value="percent">{t('billing.promo_fields.percent')}</option>
                        <option value="amount">{t('billing.promo_fields.amount')}</option>
                    </select>
                </Field>
                <Field id={ids.value} label={t('billing.promo_fields.value')} error={errors.value}>
                    <input
                        id={ids.value}
                        type="number"
                        required
                        min={1}
                        max={form.kind === 'percent' ? 100 : undefined}
                        inputMode="numeric"
                        value={form.value}
                        onChange={(e) => setForm({ ...form, value: e.target.value })}
                        aria-invalid={errors.value || errors.discount ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <fieldset className="space-y-1" aria-describedby={`${ids.products}-hint`}>
                    <legend className="text-sm font-medium">{t('billing.promo_fields.products')}</legend>
                    <p id={`${ids.products}-hint`} className="text-sm text-slate-600 dark:text-slate-400">
                        {t('billing.promo_fields.products_hint')}
                    </p>
                    {products.map((product) => (
                        <label key={product.code} className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={form.products.includes(product.code)} onChange={() => toggle(product.code)} />
                            {product.name}
                        </label>
                    ))}
                    {errors.products && <p className="text-sm text-red-700 dark:text-red-400">{errors.products}</p>}
                </fieldset>
                <Field id={ids.starts} label={t('billing.promo_fields.starts_on')} error={errors.starts_on}>
                    <input
                        id={ids.starts}
                        type="date"
                        required
                        min={today}
                        value={form.starts_on}
                        onChange={(e) => setForm({ ...form, starts_on: e.target.value })}
                        aria-invalid={errors.starts_on ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.ends} label={t('billing.promo_fields.ends_on')} hint={t('billing.promo_fields.ends_hint')} error={errors.ends_on}>
                    <input
                        id={ids.ends}
                        type="date"
                        min={form.starts_on}
                        value={form.ends_on}
                        onChange={(e) => setForm({ ...form, ends_on: e.target.value })}
                        aria-describedby={`${ids.ends}-hint`}
                        aria-invalid={errors.ends_on ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.max} label={t('billing.promo_fields.max_uses')} hint={t('billing.promo_fields.max_uses_hint')} error={errors.max_uses}>
                    <input
                        id={ids.max}
                        type="number"
                        min={1}
                        inputMode="numeric"
                        value={form.max_uses}
                        onChange={(e) => setForm({ ...form, max_uses: e.target.value })}
                        aria-describedby={`${ids.max}-hint`}
                        aria-invalid={errors.max_uses ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.per} label={t('billing.promo_fields.per_member')} error={errors.per_member}>
                    <input
                        id={ids.per}
                        type="number"
                        required
                        min={1}
                        max={100}
                        inputMode="numeric"
                        value={form.per_member}
                        onChange={(e) => setForm({ ...form, per_member: e.target.value })}
                        aria-invalid={errors.per_member ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.note} label={t('billing.promo_fields.note')} hint={t('billing.promo_fields.note_hint')} error={errors.note}>
                    <input
                        id={ids.note}
                        required
                        maxLength={200}
                        value={form.note}
                        onChange={(e) => setForm({ ...form, note: e.target.value })}
                        aria-describedby={`${ids.note}-hint`}
                        aria-invalid={errors.note ? true : undefined}
                        className={fieldClass}
                    />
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

            <ConfirmDialog
                open={stopping !== null}
                title={t('billing.stop_title', { code: stopping?.code ?? '' })}
                message={t('billing.stop_message')}
                confirmLabel={t('billing.stop')}
                tone="danger"
                requireReason
                processing={processing}
                error={stopError}
                onConfirm={stop}
                onCancel={() => setStopping(null)}
            />
        </>
    );
}
