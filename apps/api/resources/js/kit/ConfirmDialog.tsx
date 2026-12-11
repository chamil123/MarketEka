import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { useT } from '@/lib/useT';

type Props = {
    open: boolean;
    title: string;
    message: ReactNode;
    confirmLabel: string;
    tone?: 'danger' | 'default';
    /** Sensitive actions need a reason, recorded in the audit log (12). At least 10 characters. */
    requireReason?: boolean;
    processing?: boolean;
    error?: string;
    onConfirm: (reason: string) => void;
    onCancel: () => void;
    /** Drawn above the reason, given a way to fill it in (ready notes, K-L-04). */
    beforeReason?: (fill: (text: string) => void) => ReactNode;
};

const MIN_REASON = 10;

/**
 * The back office's confirm dialog (10 §14 kit), on the native <dialog>: focus stays inside,
 * Escape cancels, and the page behind cannot be clicked.
 */
export default function ConfirmDialog({ open, title, message, confirmLabel, tone = 'default', requireReason = false, processing = false, error, onConfirm, onCancel, beforeReason }: Props) {
    const t = useT();
    const ref = useRef<HTMLDialogElement>(null);
    const [reason, setReason] = useState('');
    const titleId = useId();
    const reasonId = useId();

    useEffect(() => {
        const dialog = ref.current;
        if (dialog === null) return;
        if (open && !dialog.open) {
            setReason('');
            dialog.showModal();
        } else if (!open && dialog.open) {
            dialog.close();
        }
    }, [open]);

    const ready = !requireReason || reason.trim().length >= MIN_REASON;

    return (
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            onCancel={(e) => {
                e.preventDefault();
                onCancel();
            }}
            className="m-auto w-full max-w-md rounded-lg bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-900/50 dark:bg-slate-900 dark:text-slate-100"
        >
            <form
                method="dialog"
                className="space-y-4 p-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (ready && !processing) onConfirm(reason.trim());
                }}
            >
                <h2 id={titleId} className="text-lg font-semibold">
                    {title}
                </h2>
                <div className="text-sm text-slate-700 dark:text-slate-300">{message}</div>

                {requireReason && beforeReason?.(setReason)}
                {requireReason && (
                    <div className="space-y-1">
                        <label htmlFor={reasonId} className="block text-sm font-medium">
                            {t('ui.dialog.reason')}
                        </label>
                        <textarea
                            id={reasonId}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            rows={3}
                            maxLength={500}
                            required
                            aria-describedby={`${reasonId}-help`}
                            className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-950"
                        />
                        <p id={`${reasonId}-help`} className="text-sm text-slate-600 dark:text-slate-400">
                            {t('ui.dialog.reason_help')}
                        </p>
                    </div>
                )}

                {error && (
                    <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                        {error}
                    </p>
                )}

                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onCancel} className="rounded-md border border-slate-300 px-4 py-2 text-sm dark:border-slate-700">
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
