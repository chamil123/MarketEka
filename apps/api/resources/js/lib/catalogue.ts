import type { Option } from '@/kit/FormBuilder';
import type { Params } from './i18n';

type T = (key: string, params?: Params) => string;

/** The label of a catalogue field: the Catalogue module's name for it (`t.fields`), capitalised. */
export function fieldLabel(t: T, name: string): string {
    const text = t(`fields.${name}`);

    return text.charAt(0).toLocaleUpperCase() + text.slice(1);
}

/** Choices for a select or checkbox list, labelled from a group of translations. */
export function choices(t: T, prefix: string, values: string[]): Option[] {
    return values.map((value) => ({ value, label: t(`${prefix}.${value}`) }));
}

/** Types whose values are numbers, so a range applies. */
export const NUMERIC_TYPES = ['integer', 'decimal', 'year'];

export const linkClass = 'font-medium text-brand-700 underline decoration-brand-700/30 underline-offset-2 hover:decoration-brand-700 dark:text-emerald-300 dark:decoration-emerald-300/40';

export const buttonClass =
    'inline-flex h-9 items-center justify-center gap-2 rounded-lg border border-slate-200 bg-white px-3.5 text-sm font-medium shadow-xs hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800';
