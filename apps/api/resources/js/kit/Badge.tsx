import type { ReactNode } from 'react';

export type Tone = 'dark' | 'neutral' | 'success' | 'warning' | 'danger' | 'info';

const TONES: Record<Tone, string> = {
    dark: 'bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900',
    neutral: 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
    success: 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-600/20 dark:bg-emerald-950 dark:text-emerald-200',
    warning: 'bg-amber-50 text-amber-900 ring-1 ring-amber-600/25 dark:bg-amber-950 dark:text-amber-200',
    danger: 'bg-red-600 text-white dark:bg-red-700',
    info: 'bg-sky-50 text-sky-800 ring-1 ring-sky-600/20 dark:bg-sky-950 dark:text-sky-200',
};

/**
 * A status as a small pill. The words carry the meaning; the colour only helps the eye (no
 * status is shown by colour alone).
 */
export default function Badge({ tone = 'neutral', children }: { tone?: Tone; children: ReactNode }) {
    return <span className={`inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold whitespace-nowrap ${TONES[tone]}`}>{children}</span>;
}

/** The tone of the statuses the back office shows (catalogue, members, requests, decisions). */
export function statusTone(status: string): Tone {
    switch (status) {
        case 'active':
        case 'approved':
        case 'answered':
        case 'done':
        case 'upheld':
            return 'success';
        case 'new':
        case 'open':
        case 'pending':
        case 'waiting':
        case 'received':
            return 'dark';
        case 'hidden':
        case 'draft':
        case 'paused':
        case 'in_review':
        case 'warned':
            return 'warning';
        case 'retired':
        case 'closed':
        case 'expired':
        case 'withdrawn':
            return 'neutral';
        case 'removed':
        case 'banned':
        case 'suspended':
        case 'refused':
        case 'rejected':
        case 'cancelled':
        case 'overturned':
            return 'danger';
        default:
            return 'neutral';
    }
}
