import { useEffect, useId, useMemo, useRef, useState } from 'react';
import ReadyNotes from '@/components/ReadyNotes';
import { repliesFor, type Reply } from '@/lib/replies';
import { useT } from '@/lib/useT';

export type Rule = {
    code: string;
    group: string;
    title: string;
    explanation: string;
    fix_hint: string | null;
    severity: 'minor' | 'major' | 'severe';
};

type Props = {
    open: boolean;
    title: string;
    confirmLabel: string;
    tone: 'danger' | 'default';
    rules: Rule[];
    processing: boolean;
    errors: { rule_code?: string; reason?: string };
    onConfirm: (ruleCode: string, reason: string) => void;
    onCancel: () => void;
    /** Ready notes to the seller (K-L-04), offered once a rule is chosen. */
    replies?: Reply[];
    /** The language the seller reads: a ready note goes in it. */
    sellerLocale?: string;
};

/** A note to the seller is a full sentence (Listings checks it too). */
const MIN_NOTE = 10;

/**
 * Returning or removing an ad (K-2-20): one published rule, and a note to the seller (BR7). The
 * dialog shows what the seller will read with it: the rule's title, why, and how to fix it. Ready
 * notes for the rule (K-L-04) fill the note in the seller's own language, with its meaning in the
 * moderator's; the moderator can change it.
 */
export default function DecisionDialog({ open, title, confirmLabel, tone, rules, processing, errors, onConfirm, onCancel, replies = [], sellerLocale }: Props) {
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
        for (const rule of rules) byGroup.set(rule.group, [...(byGroup.get(rule.group) ?? []), rule]);
        return [...byGroup.entries()];
    }, [rules]);
    const chosen = rules.find((rule) => rule.code === code);
    const ready = chosen !== undefined && note.trim().length >= MIN_NOTE;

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
                    if (ready && !processing) onConfirm(code, note.trim());
                }}
            >
                <h2 id={titleId} className="text-lg font-semibold">
                    {title}
                </h2>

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

                {chosen && (
                    <section className="space-y-1 rounded-lg bg-slate-100 p-3 text-sm dark:bg-slate-800" aria-live="polite">
                        <p className="font-medium">
                            {t('moderation.decide.seller_reads')}: {chosen.code} · {chosen.title} ({t(`moderation.severity.${chosen.severity}`)})
                        </p>
                        <p>{chosen.explanation}</p>
                        {chosen.fix_hint && (
                            <p>
                                <span className="font-medium">{t('moderation.decide.fix')}:</span> {chosen.fix_hint}
                            </p>
                        )}
                    </section>
                )}

                <ReadyNotes replies={repliesFor(replies, code)} sellerLocale={sellerLocale} onUse={setNote} />

                <div className="space-y-1">
                    <label htmlFor={noteId} className="block text-sm font-medium">
                        {t('moderation.decide.note')}
                    </label>
                    <textarea
                        id={noteId}
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                        rows={3}
                        maxLength={500}
                        required
                        aria-invalid={errors.reason ? true : undefined}
                        aria-describedby={`${noteId}-help`}
                        className="w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none dark:border-slate-700 dark:bg-slate-950"
                    />
                    <p id={`${noteId}-help`} className="text-sm text-slate-600 dark:text-slate-400">
                        {t('moderation.decide.note_hint')}
                    </p>
                    {errors.reason && (
                        <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                            {errors.reason}
                        </p>
                    )}
                </div>

                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onCancel} className="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-medium shadow-xs hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800">
                        {t('ui.common.cancel')}
                    </button>
                    <button
                        type="submit"
                        disabled={!ready || processing}
                        className={`rounded-md px-4 py-2 text-sm font-medium text-white disabled:opacity-50 ${
                            tone === 'danger' ? 'bg-red-700 hover:bg-red-800' : 'bg-brand-600 hover:bg-brand-700'
                        }`}
                    >
                        {processing ? t('ui.common.working') : confirmLabel}
                    </button>
                </div>
            </form>
        </dialog>
    );
}
