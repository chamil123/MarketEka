import type { InertiaFormProps } from '@inertiajs/react';
import type { FormEvent, HTMLAttributes, ReactNode } from 'react';
import Icon from '@/kit/Icon';
import { useT } from '@/lib/useT';

/** `visual`: a picture shown above the label, for the `tiles` field (an icon to choose). */
export type Option = { value: string; label: string; visual?: ReactNode };

export type Field = {
    name: string;
    label: string;
    /**
     * text, email, password, number, textarea: a value.
     * select: one of `options` (`empty` adds a "none" choice, sent as null).
     * checkbox: true or false. checkboxes: a list of `options` values.
     * lines: a list of strings, one per line. heading: a section title, no value.
     * date: a day, as YYYY-MM-DD (`min` and `max` bound it).
     * tiles: one of `options`, as a grid of choices with their `visual` (`empty` adds a "none"
     * tile, sent as null); radio buttons underneath, so arrow keys move between them.
     */
    type?: 'text' | 'email' | 'password' | 'number' | 'date' | 'textarea' | 'select' | 'checkbox' | 'checkboxes' | 'tiles' | 'lines' | 'heading';
    options?: Option[];
    empty?: string;
    help?: ReactNode;
    /** heading: a line under the section's title saying what the section is for. */
    description?: ReactNode;
    /** Share a row on wide screens. */
    width?: 'full' | 'half' | 'third';
    autoComplete?: string;
    inputMode?: HTMLAttributes<HTMLInputElement>['inputMode'];
    autoFocus?: boolean;
    required?: boolean;
    maxLength?: number;
    min?: string;
    max?: string;
    lang?: string;
    /** textarea: its height in lines (3 by default). */
    rows?: number;
};

type Props<TForm extends Record<string, any>> = {
    form: InertiaFormProps<TForm>;
    fields: Field[];
    submitLabel: string;
    onSubmit: () => void;
    footer?: ReactNode;
    /** A narrow form (sign-in): the button across the whole width, the footer under it. */
    stacked?: boolean;
};

const inputClass =
    'w-full rounded-lg border bg-white px-3 shadow-xs placeholder:text-slate-400 focus:ring-3 focus:ring-brand-600/20 focus:outline-none aria-invalid:border-red-600 aria-invalid:focus:ring-red-600/20 dark:bg-slate-900';

const span = { full: 'md:col-span-6', half: 'md:col-span-3', third: 'md:col-span-2' } as const;

/**
 * The back office's form (10 §14 kit): fields from a list, Laravel's validation errors under
 * each field (including errors on list items, such as `aliases.2`), the button disabled while
 * sending. Staff forms never edit a seller's ad (BR6).
 */
export default function FormBuilder<TForm extends Record<string, any>>({ form, fields, submitLabel, onSubmit, footer, stacked = false }: Props<TForm>) {
    const t = useT();
    const errors = form.errors as Record<string, string | undefined>;
    const data = form.data as Record<string, unknown>;
    const set = (name: string, value: unknown) => (form.setData as unknown as (key: string, value: unknown) => void)(name, value);

    const errorFor = (name: string): string | undefined => {
        const messages = Object.entries(errors)
            .filter(([key, message]) => (key === name || key.startsWith(`${name}.`)) && message !== undefined)
            .map(([, message]) => message as string);

        return messages.length > 0 ? [...new Set(messages)].join(' ') : undefined;
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        onSubmit();
    };

    return (
        <form onSubmit={submit} noValidate className="grid grid-cols-1 gap-x-5 gap-y-4 md:grid-cols-6">
            {fields.map((field, index) => {
                if (field.type === 'heading') {
                    return (
                        <div key={field.name} className={`md:col-span-6 ${index > 0 ? 'mt-2 border-t border-slate-100 pt-5 dark:border-slate-800' : ''}`}>
                            <h2 className="text-base font-semibold">{field.label}</h2>
                            {field.description && <p className="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{field.description}</p>}
                        </div>
                    );
                }

                const id = `field-${field.name}`;
                const error = errorFor(field.name);
                const described = [error ? `${id}-error` : null, field.help ? `${id}-help` : null].filter(Boolean).join(' ') || undefined;
                const value = data[field.name];
                const aria = { 'aria-invalid': error ? true : undefined, 'aria-describedby': described };

                let control: ReactNode;
                switch (field.type) {
                    case 'textarea':
                    case 'lines':
                        control = (
                            <textarea
                                id={id}
                                name={field.name}
                                lang={field.lang}
                                rows={field.rows ?? (field.type === 'lines' ? 4 : 3)}
                                maxLength={field.maxLength}
                                value={field.type === 'lines' ? ((value as string[] | undefined) ?? []).join('\n') : ((value as string | null) ?? '')}
                                onChange={(e) => set(field.name, field.type === 'lines' ? e.target.value.split('\n') : e.target.value)}
                                className={`${inputClass} py-2`}
                                {...aria}
                            />
                        );
                        break;
                    case 'select':
                        control = (
                            <div className="relative">
                                <select
                                    id={id}
                                    name={field.name}
                                    value={value === null || value === undefined ? '' : String(value)}
                                    onChange={(e) => set(field.name, e.target.value === '' ? null : e.target.value)}
                                    className={`${inputClass} h-10 appearance-none pe-9`}
                                    {...aria}
                                >
                                    {field.empty !== undefined && <option value="">{field.empty}</option>}
                                    {(field.options ?? []).map((option) => (
                                        <option key={option.value} value={option.value}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                                <Icon name="chevronDown" className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-slate-500" />
                            </div>
                        );
                        break;
                    case 'checkbox':
                        control = (
                            <label className="flex items-center gap-2.5">
                                <input id={id} type="checkbox" checked={value === true} onChange={(e) => set(field.name, e.target.checked)} className="size-4 accent-brand-600" {...aria} />
                                <span className="text-sm font-medium">{field.label}</span>
                            </label>
                        );
                        break;
                    case 'tiles': {
                        const choices: Option[] = [...(field.empty !== undefined ? [{ value: '', label: field.empty }] : []), ...(field.options ?? [])];
                        const current = value === null || value === undefined ? '' : String(value);
                        control = (
                            <div id={id} role="radiogroup" aria-labelledby={`${id}-label`} className="grid grid-cols-3 gap-2 sm:grid-cols-5 lg:grid-cols-7" {...aria}>
                                {choices.map((option) => (
                                    <label
                                        key={option.value}
                                        className="flex cursor-pointer flex-col items-center gap-1 rounded-lg border border-slate-200 p-2 text-center text-xs hover:border-slate-400 has-checked:border-brand-600 has-checked:bg-emerald-50 has-checked:ring-2 has-checked:ring-brand-600 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand-600 dark:border-slate-700 dark:has-checked:bg-emerald-950"
                                    >
                                        <input
                                            type="radio"
                                            name={field.name}
                                            value={option.value}
                                            checked={current === option.value}
                                            onChange={() => set(field.name, option.value === '' ? null : option.value)}
                                            className="sr-only"
                                        />
                                        <span className="flex size-12 items-center justify-center rounded-lg bg-slate-50 dark:bg-slate-100">{option.visual}</span>
                                        <span>{option.label}</span>
                                    </label>
                                ))}
                            </div>
                        );
                        break;
                    }
                    case 'checkboxes': {
                        const chosen = (value as string[] | undefined) ?? [];
                        control = (
                            <div id={id} role="group" aria-labelledby={`${id}-label`} className="flex flex-wrap gap-x-4 gap-y-1" {...aria}>
                                {(field.options ?? []).map((option) => (
                                    <label key={option.value} className="flex items-center gap-2 text-sm">
                                        <input
                                            className="size-4 accent-brand-600"
                                            type="checkbox"
                                            checked={chosen.includes(option.value)}
                                            onChange={(e) => set(field.name, e.target.checked ? [...chosen, option.value] : chosen.filter((v) => v !== option.value))}
                                        />
                                        <span>{option.label}</span>
                                    </label>
                                ))}
                            </div>
                        );
                        break;
                    }
                    default:
                        control = (
                            <input
                                id={id}
                                name={field.name}
                                type={field.type ?? 'text'}
                                lang={field.lang}
                                value={value === null || value === undefined ? '' : String(value)}
                                required={field.required}
                                autoFocus={field.autoFocus}
                                autoComplete={field.autoComplete}
                                inputMode={field.inputMode}
                                maxLength={field.maxLength}
                                min={field.min}
                                max={field.max}
                                onChange={(e) => set(field.name, e.target.value)}
                                className={`${inputClass} h-10`}
                                {...aria}
                            />
                        );
                }

                return (
                    <div key={field.name} className={`space-y-1 ${span[field.width ?? 'full']}`}>
                        {field.type !== 'checkbox' && (
                            <label id={`${id}-label`} htmlFor={field.type === 'checkboxes' || field.type === 'tiles' ? undefined : id} className="block text-sm font-medium text-slate-700 dark:text-slate-300">
                                {field.label}
                            </label>
                        )}
                        {control}
                        {field.help && (
                            <p id={`${id}-help`} className="text-sm text-slate-600 dark:text-slate-400">
                                {field.help}
                            </p>
                        )}
                        {error && (
                            <p id={`${id}-error`} role="alert" className="text-sm text-red-700 dark:text-red-400">
                                {error}
                            </p>
                        )}
                    </div>
                );
            })}

            <div
                className={
                    stacked
                        ? 'space-y-3 md:col-span-6'
                        : 'mt-2 flex flex-wrap items-center justify-end gap-3 border-t border-slate-100 pt-4 md:col-span-6 dark:border-slate-800'
                }
            >
                {!stacked && footer && <div className="me-auto text-sm">{footer}</div>}
                <button
                    type="submit"
                    disabled={form.processing}
                    className={`inline-flex h-10 w-full items-center justify-center rounded-lg bg-brand-600 px-6 text-sm font-semibold text-white shadow-xs hover:bg-brand-700 disabled:opacity-60 ${stacked ? '' : 'sm:w-auto'}`}
                >
                    {form.processing ? t('ui.common.working') : submitLabel}
                </button>
                {stacked && footer}
            </div>
        </form>
    );
}
