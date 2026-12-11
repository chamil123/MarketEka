import { useEffect, useId, useRef, useState } from 'react';
import type { Rule } from '@/components/DecisionDialog';
import { useT } from '@/lib/useT';

type Props = {
    open: boolean;
    title: string;
    /** What the sanction does, so staff read it before they confirm. */
    effect: string;
    confirmLabel: string;
    rules: Rule[];
    /** Suspensions ask how long; warnings and bans do not. */
    withDays?: boolean;
    processing: boolean;
    errors: { rule_code?: string; reason?: string; days?: string };
    onConfirm: (input: { rule_code: string; reason: string; days?: string }) => void;
    onCancel: () => void;
};

/** A reason is a full sentence (the server checks it too). */
const MIN_REASON = 10;

const DAYS = ['1', '7', '30', 'lifted'];

/**
 * Warning, suspending or banning a member (K-2-21): under a published rule, with a reason for
 * staff, recorded in the audit log; a suspension for some days or until lifted.
 */
export default function SanctionDialog({ open, title, effect, confirmLabel, rules, withDays = false, processing, errors, onConfirm, onCancel }: Props) {
    const t = useT();
    const ref = useRef<HTMLDialogElement>(null);
    const [code, setCode] = useState('');
    const [reason, setReason] = useState('');
    const [days, setDays] = useState('7');
    const id = useId();

    useEffect(() => {
        const dialog = ref.current;
        if (dialog === null) return;
        if (open && !dialog.open) {
            setCode('');
            setReason('');
            setDays('7');
            dialog.showModal();
        } else if (!open && dialog.open) {
            dialog.close();
        }
    }, [open]);

    const ready = code !== '' && reason.trim().length >= MIN_REASON;
    const field = 'w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none text-sm dark:border-slate-700 dark:bg-slate-950';

    return (
        <dialog ref={ref} aria-labelledby={`${id}-title`} onCancel={onCancel} className="w-full max-w-lg rounded-2xl p-0 backdrop:bg-slate-900/50 dark:bg-slate-900 dark:text-slate-100">
            <form
                method="dialog"
                className="space-y-4 p-5"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (ready) onConfirm({ rule_code: code, reason, ...(withDays ? { days } : {}) });
                }}
            >
                <h2 id={`${id}-title`} className="text-lg font-semibold">
                    {title}
                </h2>
                <p className="text-sm text-slate-600 dark:text-slate-400">{effect}</p>

                <div className="space-y-1">
                    <label htmlFor={`${id}-rule`} className="text-sm font-medium">
                        {t('members.actions.rule')}
                    </label>
                    <select id={`${id}-rule`} value={code} onChange={(event) => setCode(event.target.value)} className={field} aria-invalid={errors.rule_code ? true : undefined}>
                        <option value="">{t('members.actions.choose_rule')}</option>
                        {rules.map((rule) => (
                            <option key={rule.code} value={rule.code}>
                                {rule.code} {rule.title}
                            </option>
                        ))}
                    </select>
                    {errors.rule_code && <p className="text-sm text-red-700 dark:text-red-400">{errors.rule_code}</p>}
                </div>

                {withDays && (
                    <div className="space-y-1">
                        <label htmlFor={`${id}-days`} className="text-sm font-medium">
                            {t('members.actions.days')}
                        </label>
                        <select id={`${id}-days`} value={days} onChange={(event) => setDays(event.target.value)} className={field}>
                            {DAYS.map((value) => (
                                <option key={value} value={value}>
                                    {t(`members.actions.day_options.${value}`)}
                                </option>
                            ))}
                        </select>
                        {errors.days && <p className="text-sm text-red-700 dark:text-red-400">{errors.days}</p>}
                    </div>
                )}

                <div className="space-y-1">
                    <label htmlFor={`${id}-reason`} className="text-sm font-medium">
                        {t('members.actions.reason')}
                    </label>
                    <textarea id={`${id}-reason`} value={reason} onChange={(event) => setReason(event.target.value)} rows={3} maxLength={1000} aria-describedby={`${id}-hint`} className={field} />
                    <p id={`${id}-hint`} className="text-xs text-slate-500">
                        {t('members.actions.reason_hint')}
                    </p>
                    {errors.reason && <p className="text-sm text-red-700 dark:text-red-400">{errors.reason}</p>}
                </div>

                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onCancel} className="rounded-lg px-3 py-1.5 text-sm hover:bg-slate-100 dark:hover:bg-slate-800">
                        {t('members.actions.cancel')}
                    </button>
                    <button type="submit" disabled={!ready || processing} className="rounded-lg bg-red-700 px-3.5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-800 disabled:opacity-50">
                        {confirmLabel}
                    </button>
                </div>
            </form>
        </dialog>
    );
}
