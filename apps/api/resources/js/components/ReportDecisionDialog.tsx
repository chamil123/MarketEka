import { useEffect, useId, useMemo, useRef, useState } from 'react';
import type { Rule } from '@/components/DecisionDialog';
import { useT } from '@/lib/useT';

type Props = {
    open: boolean;
    title: string;
    message: string;
    confirmLabel: string;
    /** The rule found broken, chosen from these; none to choose when null ("no rule broken"). */
    rules: Rule[] | null;
    processing: boolean;
    errors: { rule_code?: string; note?: string };
    onConfirm: (ruleCode: string | null, note: string) => void;
    onCancel: () => void;
};

/**
 * Deciding the reports of a case (K-4-08): "no rule broken", or "action taken" under the rule that
 * was broken, each with an optional internal note that members never read.
 */
export default function ReportDecisionDialog({ open, title, message, confirmLabel, rules, processing, errors, onConfirm, onCancel }: Props) {
    const t = useT();
    const ref = useRef<HTMLDialogElement>(null);
    const [code, setCode] = useState('');
    const [note, setNote] = useState('');
    const titleId = useId();
    const ruleId = useId();
    const noteId = useId();

    useEffect(() => {
        const dialog = ref.current;
        if (dialog === null) return;
        if (open && !dialog.open) {
            setCode('');
            setNote('');
            dialog.showModal();
        } else if (!open && dialog.open) {
            dialog.close();
        }
    }, [open]);

    const groups = useMemo(() => {
        const byGroup = new Map<string, Rule[]>();
        for (const rule of rules ?? []) byGroup.set(rule.group, [...(byGroup.get(rule.group) ?? []), rule]);
        return [...byGroup.entries()];
    }, [rules]);
    const ready = rules === null || code !== '';

    return (
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            onCancel={(e) => {
                e.preventDefault();
                onCancel();
            }}
            className="m-auto w-full max-w-xl rounded-2xl bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-900/50 dark:bg-slate-900 dark:text-slate-100"
        >
            <form
                method="dialog"
                className="space-y-4 p-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (ready && !processing) onConfirm(rules === null ? null : code, note.trim());
                }}
            >
                <h2 id={titleId} className="text-lg font-semibold">
                    {title}
                </h2>
                <p className="text-sm text-slate-700 dark:text-slate-300">{message}</p>

                {rules !== null && (
                    <div className="space-y-1">
                        <label htmlFor={ruleId} className="block text-sm font-medium">
                            {t('moderation.decide.rule')}
                        </label>
                        <select
                            id={ruleId}
                            value={code}
                            onChange={(e) => setCode(e.target.value)}
                            required
                            aria-invalid={errors.rule_code ? true : undefined}
                            aria-describedby={errors.rule_code ? `${ruleId}-error` : undefined}
                            className="w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none dark:border-slate-700 dark:bg-slate-950"
                        >
                            <option value="">{t('moderation.decide.choose_rule')}</option>
                            {groups.map(([group, items]) => (
                                <optgroup key={group} label={group}>
                                    {items.map((rule) => (
                                        <option key={rule.code} value={rule.code}>
                                            {rule.code} · {rule.title}
                                        </option>
                                    ))}
                                </optgroup>
                            ))}
                        </select>
                        {errors.rule_code && (
                            <p id={`${ruleId}-error`} role="alert" className="text-sm text-red-700 dark:text-red-400">
                                {errors.rule_code}
                            </p>
                        )}
                    </div>
                )}

                <div className="space-y-1">
                    <label htmlFor={noteId} className="block text-sm font-medium">
                        {t('moderation.reports.decide.note')}
                    </label>
                    <textarea
                        id={noteId}
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                        rows={3}
                        maxLength={1000}
                        aria-invalid={errors.note ? true : undefined}
                        aria-describedby={`${noteId}-help`}
                        className="w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none dark:border-slate-700 dark:bg-slate-950"
                    />
                    <p id={`${noteId}-help`} className="text-sm text-slate-600 dark:text-slate-400">
                        {t('moderation.reports.decide.note_hint')}
                    </p>
                    {errors.note && (
                        <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                            {errors.note}
                        </p>
                    )}
                </div>

                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onCancel} className="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium shadow-xs hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800">
                        {t('ui.common.cancel')}
                    </button>
                    <button type="submit" disabled={!ready || processing} className="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-700 disabled:opacity-50">
                        {processing ? t('ui.common.working') : confirmLabel}
                    </button>
                </div>
            </form>
        </dialog>
    );
}
