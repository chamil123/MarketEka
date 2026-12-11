import { type ReactNode, useEffect, useId, useRef } from 'react';
import { buttonClass } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

export const fieldClass = 'w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none dark:border-slate-700 dark:bg-slate-950';

type Props = {
    open: boolean;
    title: string;
    intro?: string;
    submitLabel: string;
    processing: boolean;
    onSubmit: () => void;
    onCancel: () => void;
    children: ReactNode;
};

/** A modal form (K-6-01): its fields, then Cancel and the action. Escape cancels. */
export default function FormDialog({ open, title, intro, submitLabel, processing, onSubmit, onCancel, children }: Props) {
    const t = useT();
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();

    useEffect(() => {
        const dialog = ref.current;
        if (dialog === null) return;
        if (open && !dialog.open) dialog.showModal();
        else if (!open && dialog.open) dialog.close();
    }, [open]);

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
                    if (!processing) onSubmit();
                }}
            >
                <h2 id={titleId} className="text-lg font-semibold">
                    {title}
                </h2>
                {intro && <p className="text-sm text-slate-600 dark:text-slate-400">{intro}</p>}
                {children}
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onCancel} className={buttonClass}>
                        {t('ui.common.cancel')}
                    </button>
                    <button type="submit" disabled={processing} className="rounded-md bg-brand-700 px-4 py-2 text-sm font-medium text-white hover:bg-brand-800 disabled:opacity-50">
                        {processing ? t('ui.common.working') : submitLabel}
                    </button>
                </div>
            </form>
        </dialog>
    );
}

/** A labelled field with its hint and its error, for FormDialog. */
export function Field({ id, label, hint, error, children }: { id: string; label: string; hint?: string; error?: string; children: ReactNode }) {
    return (
        <div className="space-y-1">
            <label htmlFor={id} className="block text-sm font-medium">
                {label}
            </label>
            {children}
            {hint && (
                <p id={`${id}-hint`} className="text-sm text-slate-600 dark:text-slate-400">
                    {hint}
                </p>
            )}
            {error && (
                <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                    {error}
                </p>
            )}
        </div>
    );
}
