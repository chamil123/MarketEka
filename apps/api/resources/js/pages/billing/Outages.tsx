import { Head, router } from '@inertiajs/react';
import { useId, useState } from 'react';
import DataTable from '@/kit/DataTable';
import FormDialog, { Field, fieldClass } from '@/kit/FormDialog';
import { buttonClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: string;
    what: 'site' | 'search';
    starts_at: string;
    ends_at: string;
    reason: string;
    recorded_by: string | null;
    boosts_extended: number;
    bumps_repeated: number;
};

type Props = {
    outages: TablePage<Row>;
    query: TableQuery;
    /** the shortest outage that counts, in minutes */
    minutes: number;
    /** how far back an outage can be recorded */
    max_age_days: number;
    /** now in the market's time, as a datetime-local value */
    now: string;
    /** null when the viewer may not record one */
    record_url: string | null;
};

type Form = { what: 'site' | 'search'; starts_at: string; ends_at: string; reason: string };
type Errors = Partial<Record<keyof Form, string>>;

/**
 * Outages (K-6-08): times when the site, or its search, did not work. Recording one gives the
 * boosts that ran through it their time again: a running boost is made longer, an ended one runs
 * again while its ad is live, and a bump done during it is done again. Times are in the market's
 * time; each record has a reason and is audited. Nothing here is changed or deleted afterwards.
 */
export default function Outages({ outages, query, minutes, max_age_days, now, record_url }: Props) {
    const t = useT();
    const ids = { what: useId(), starts: useId(), ends: useId(), reason: useId() };
    const blank: Form = { what: 'site', starts_at: '', ends_at: '', reason: '' };
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState<Form>(blank);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const submit = () => {
        if (record_url === null) return;
        router.post(record_url, form, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setOpen(false),
            onError: (e) => setErrors(e as Errors),
        });
    };

    return (
        <>
            <Head title={t('billing.outages_title')} />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold">{t('billing.outages_title')}</h1>
                    <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('billing.outages_intro', { minutes, days: max_age_days })}</p>
                </div>
                {record_url !== null && (
                    <button
                        type="button"
                        onClick={() => {
                            setForm(blank);
                            setErrors({});
                            setOpen(true);
                        }}
                        className={buttonClass}
                    >
                        {t('billing.record_outage')}
                    </button>
                )}
            </div>
            {outages.total === 0 && <p className="text-sm">{t('billing.outages_empty')}</p>}

            <DataTable
                prop="outages"
                caption={t('billing.outages_title')}
                page={outages}
                query={query}
                defaults={{ sort: 'starts_at', direction: 'desc' }}
                rowKey={(row) => row.id}
                columns={[
                    {
                        key: 'starts_at',
                        label: t('billing.outage_columns.when'),
                        sort: 'starts_at',
                        render: (row) => <span className="tabular-nums">{t('billing.promo_dates', { from: row.starts_at, to: row.ends_at })}</span>,
                    },
                    { key: 'what', label: t('billing.outage_columns.what'), render: (row) => t(`billing.outage_what.${row.what}`) },
                    {
                        key: 'reason',
                        label: t('billing.outage_columns.reason'),
                        render: (row) => (
                            <span>
                                <span className="whitespace-pre-line">{row.reason}</span>
                                {row.recorded_by && <span className="block text-xs text-slate-500">{row.recorded_by}</span>}
                            </span>
                        ),
                    },
                    {
                        key: 'effect',
                        label: t('billing.outage_columns.effect'),
                        render: (row) => <span className="tabular-nums">{t('billing.outage_effect', { boosts: row.boosts_extended, bumps: row.bumps_repeated })}</span>,
                    },
                ]}
            />

            <FormDialog
                open={open}
                title={t('billing.record_outage')}
                intro={t('billing.record_outage_help', { minutes, days: max_age_days })}
                submitLabel={t('billing.record_outage')}
                processing={processing}
                onSubmit={submit}
                onCancel={() => setOpen(false)}
            >
                <Field id={ids.what} label={t('billing.outage_fields.what')} error={errors.what}>
                    <select id={ids.what} value={form.what} onChange={(e) => setForm({ ...form, what: e.target.value as Form['what'] })} className={fieldClass}>
                        <option value="site">{t('billing.outage_what.site')}</option>
                        <option value="search">{t('billing.outage_what.search')}</option>
                    </select>
                </Field>
                <Field id={ids.starts} label={t('billing.outage_fields.starts_at')} error={errors.starts_at}>
                    <input
                        id={ids.starts}
                        type="datetime-local"
                        required
                        max={now}
                        value={form.starts_at}
                        onChange={(e) => setForm({ ...form, starts_at: e.target.value })}
                        aria-invalid={errors.starts_at ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.ends} label={t('billing.outage_fields.ends_at')} error={errors.ends_at}>
                    <input
                        id={ids.ends}
                        type="datetime-local"
                        required
                        min={form.starts_at || undefined}
                        max={now}
                        value={form.ends_at}
                        onChange={(e) => setForm({ ...form, ends_at: e.target.value })}
                        aria-invalid={errors.ends_at ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.reason} label={t('billing.fields.reason')} hint={t('billing.outage_fields.reason_hint')} error={errors.reason}>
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
