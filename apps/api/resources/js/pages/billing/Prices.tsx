import { Head, router } from '@inertiajs/react';
import { useId, useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import FormDialog, { Field, fieldClass } from '@/kit/FormDialog';
import { buttonClass } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

type Price = { id: number; group: string | null; amount: string; from: string; current: boolean; cancel_url: string | null };
type Product = { code: string; kind: 'boost' | 'plan'; name: string; description: string; active: boolean; prices: Price[] };
type Group = { id: number; name: string };

type Props = {
    products: Product[];
    groups: Group[];
    earliest: string;
    today: string;
    notice_days: number;
    store_url: string;
};

type Errors = Partial<Record<'product' | 'category_id' | 'amount' | 'starts_on' | 'reason', string>>;

/**
 * Prices (K-6-01; BR9): each product's price in force and those to come. A new or higher price is
 * published `notice_days` ahead; a lower one may start today. Prices are never edited: a new one
 * is published, and one that has not started can be withdrawn. Both with a reason.
 */
export default function Prices({ products, groups, earliest, today, notice_days, store_url }: Props) {
    const t = useT();
    const ids = { product: useId(), group: useId(), amount: useId(), starts: useId(), reason: useId() };
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({ product: '', category_id: '', amount: '', starts_on: earliest, reason: '' });
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);
    const [withdrawing, setWithdrawing] = useState<Price | null>(null);
    const [withdrawError, setWithdrawError] = useState<string | undefined>();

    const start = (product: string) => {
        setForm({ product, category_id: '', amount: '', starts_on: earliest, reason: '' });
        setErrors({});
        setOpen(true);
    };

    const submit = () =>
        router.post(
            store_url,
            { ...form, category_id: form.category_id === '' ? null : Number(form.category_id), amount: Number(form.amount) },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setOpen(false),
                onError: (e) => setErrors(e as Errors),
            },
        );

    const withdraw = (reason: string) => {
        if (withdrawing?.cancel_url == null) return;
        router.post(
            withdrawing.cancel_url,
            { reason },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setWithdrawing(null),
                onError: (e) => setWithdrawError(e.reason),
            },
        );
    };

    const kinds: Product['kind'][] = ['boost', 'plan'];

    return (
        <>
            <Head title={t('billing.prices_title')} />
            <h1 className="text-2xl font-semibold">{t('billing.prices_title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('billing.prices_intro', { days: notice_days })}</p>

            {kinds.map((kind) => (
                <section key={kind} className="space-y-3">
                    <h2 className="text-lg font-semibold">{t(`billing.kinds.${kind}`)}</h2>
                    <ul className="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                        {products
                            .filter((product) => product.kind === kind)
                            .map((product) => (
                                <li key={product.code} className="flex flex-wrap items-start justify-between gap-3 p-4">
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <p className="font-medium">{product.name}</p>
                                        <p className="text-sm text-slate-600 dark:text-slate-400">{product.description}</p>
                                        {product.prices.length === 0 ? (
                                            <p className="text-sm text-amber-800 dark:text-amber-300">{t('billing.none')}</p>
                                        ) : (
                                            <ul className="space-y-1 text-sm">
                                                {product.prices.map((price) => (
                                                    <li key={price.id} className="flex flex-wrap items-center gap-2">
                                                        <span className="font-medium tabular-nums">{price.amount}</span>
                                                        <span className="text-slate-600 dark:text-slate-400">
                                                            {price.group ?? t('billing.everyone')} · {price.current ? t('billing.in_force', { from: price.from }) : t('billing.from', { from: price.from })}
                                                        </span>
                                                        {!price.current && (
                                                            <span className="rounded-full bg-sky-100 px-2 py-0.5 text-xs text-sky-900 dark:bg-sky-950 dark:text-sky-200">{t('billing.to_come')}</span>
                                                        )}
                                                        {price.cancel_url !== null && (
                                                            <button
                                                                type="button"
                                                                onClick={() => {
                                                                    setWithdrawError(undefined);
                                                                    setWithdrawing(price);
                                                                }}
                                                                className="text-sm text-red-800 underline underline-offset-2 dark:text-red-300"
                                                            >
                                                                {t('billing.withdraw')}
                                                            </button>
                                                        )}
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                    <button type="button" onClick={() => start(product.code)} className={buttonClass}>
                                        {t('billing.new_price')}
                                    </button>
                                </li>
                            ))}
                    </ul>
                </section>
            ))}

            <FormDialog
                open={open}
                title={t('billing.new_price_title', { product: products.find((p) => p.code === form.product)?.name ?? '' })}
                submitLabel={t('billing.publish')}
                processing={processing}
                onSubmit={submit}
                onCancel={() => setOpen(false)}
            >
                {errors.product && (
                    <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                        {errors.product}
                    </p>
                )}
                <Field id={ids.group} label={t('billing.fields.group')} hint={t('billing.fields.group_hint')} error={errors.category_id}>
                    <select id={ids.group} value={form.category_id} onChange={(e) => setForm({ ...form, category_id: e.target.value })} className={fieldClass}>
                        <option value="">{t('billing.everyone')}</option>
                        {groups.map((group) => (
                            <option key={group.id} value={group.id}>
                                {group.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id={ids.amount} label={t('billing.fields.amount')} error={errors.amount}>
                    <input
                        id={ids.amount}
                        type="number"
                        inputMode="numeric"
                        min={1}
                        step={1}
                        required
                        value={form.amount}
                        onChange={(e) => setForm({ ...form, amount: e.target.value })}
                        aria-invalid={errors.amount ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.starts} label={t('billing.fields.starts_on')} hint={t('billing.fields.starts_hint', { date: earliest })} error={errors.starts_on}>
                    <input
                        id={ids.starts}
                        type="date"
                        min={today}
                        required
                        value={form.starts_on}
                        onChange={(e) => setForm({ ...form, starts_on: e.target.value })}
                        aria-describedby={`${ids.starts}-hint`}
                        aria-invalid={errors.starts_on ? true : undefined}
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
                open={withdrawing !== null}
                title={t('billing.withdraw_title', { amount: withdrawing?.amount ?? '', from: withdrawing?.from ?? '' })}
                message={t('billing.withdraw_message')}
                confirmLabel={t('billing.withdraw')}
                tone="danger"
                requireReason
                processing={processing}
                error={withdrawError}
                onConfirm={withdraw}
                onCancel={() => setWithdrawing(null)}
            />
        </>
    );
}
