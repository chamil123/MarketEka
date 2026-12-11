import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import FormDialog, { Field, fieldClass } from '@/kit/FormDialog';
import { buttonClass } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

export type Credits = {
    items: { id: string; product: string; units: number; left: number; source: 'launch' | 'staff'; expires_at: string; by: string | null; reason: string | null }[];
    boosts: { code: string; name: string }[];
    give_url: string | null;
    max_units: number;
    max_days: number;
};

type Errors = Partial<Record<'member' | 'product' | 'units' | 'days' | 'reason', string>>;

const panel = 'space-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';

/**
 * A member's free boosts (K-6-10): each grant, how many are left and until when; staff who give
 * boosts can give some, with a reason (audited). Not money: never sold, passed on or refunded.
 */
export default function CreditsPanel({ credits }: { credits: Credits }) {
    const t = useT();
    const ids = { product: useId(), units: useId(), days: useId(), reason: useId() };
    const blank = { product: credits.boosts[0]?.code ?? '', units: '1', days: '30', reason: '' };
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState(blank);
    const [errors, setErrors] = useState<Errors>({});
    const [processing, setProcessing] = useState(false);

    const submit = () => {
        if (credits.give_url === null) return;
        router.post(
            credits.give_url,
            { ...form, units: Number(form.units), days: Number(form.days) },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setOpen(false),
                onError: (e) => setErrors(e as Errors),
            },
        );
    };

    return (
        <section className={panel}>
            <div className="flex flex-wrap items-start justify-between gap-2">
                <h2 className="text-lg font-semibold">{t('members.credits.title')}</h2>
                {credits.give_url !== null && credits.boosts.length > 0 && (
                    <button
                        type="button"
                        className={buttonClass}
                        onClick={() => {
                            setForm(blank);
                            setErrors({});
                            setOpen(true);
                        }}
                    >
                        {t('members.credits.give')}
                    </button>
                )}
            </div>
            <p className="text-sm text-slate-600 dark:text-slate-400">{t('members.credits.intro')}</p>
            {credits.items.length === 0 ? (
                <p className="text-sm">{t('members.credits.none')}</p>
            ) : (
                <ul className="space-y-2 text-sm">
                    {credits.items.map((item) => (
                        <li key={item.id}>
                            <span className="font-medium">{item.product}</span> · {t('members.credits.row', { left: item.left, units: item.units, date: item.expires_at })}
                            <span className="block text-xs text-slate-500">
                                {t(`members.credits.sources.${item.source}`)}
                                {item.by && ` · ${t('members.credits.by', { name: item.by, reason: item.reason ?? '' })}`}
                            </span>
                        </li>
                    ))}
                </ul>
            )}

            <FormDialog
                open={open}
                title={t('members.credits.give_title')}
                intro={t('members.credits.give_help')}
                submitLabel={t('members.credits.give')}
                processing={processing}
                onSubmit={submit}
                onCancel={() => setOpen(false)}
            >
                {errors.member && <p className="text-sm text-red-700 dark:text-red-400">{errors.member}</p>}
                <Field id={ids.product} label={t('members.credits.fields.product')} error={errors.product}>
                    <select id={ids.product} value={form.product} onChange={(e) => setForm({ ...form, product: e.target.value })} className={fieldClass}>
                        {credits.boosts.map((boost) => (
                            <option key={boost.code} value={boost.code}>
                                {boost.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id={ids.units} label={t('members.credits.fields.units')} error={errors.units}>
                    <input
                        id={ids.units}
                        type="number"
                        required
                        min={1}
                        max={credits.max_units}
                        inputMode="numeric"
                        value={form.units}
                        onChange={(e) => setForm({ ...form, units: e.target.value })}
                        aria-invalid={errors.units ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.days} label={t('members.credits.fields.days')} error={errors.days}>
                    <input
                        id={ids.days}
                        type="number"
                        required
                        min={1}
                        max={credits.max_days}
                        inputMode="numeric"
                        value={form.days}
                        onChange={(e) => setForm({ ...form, days: e.target.value })}
                        aria-invalid={errors.days ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
                <Field id={ids.reason} label={t('members.credits.fields.reason')} hint={t('members.credits.fields.reason_hint')} error={errors.reason}>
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
        </section>
    );
}
