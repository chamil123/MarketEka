import { http, usePage } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import { change, optionsFor, sections, text, type CheckResult, type PreviewField, type PreviewForm } from '@/lib/preview';
import { useT } from '@/lib/useT';

const inputClass = 'w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none aria-invalid:border-red-600 dark:border-slate-700 dark:bg-slate-900';

/**
 * The posting form as a seller will see it (K-1-22, ADM-01), drawn from the saved definitions in
 * the language chosen, for the ad type chosen. Every change is checked by the server with the
 * rules ads are saved with (K-1-21), which also decides what is shown and required.
 */
export default function FormPreview({ form, url }: { form: PreviewForm; url: string }) {
    const t = useT();
    const { app } = usePage().props;
    const [locale, setLocale] = useState<string>(app.locale);
    const [adType, setAdType] = useState<string>(form.ad_types[0] ?? 'sell');
    const [values, setValues] = useState<Record<string, unknown>>({});
    const [result, setResult] = useState<CheckResult | null>(null);

    useEffect(() => {
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            http.getClient()
                .request({ method: 'post', url, data: { ad_type: adType, locale, values }, headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((response) => setResult(JSON.parse(response.data) as CheckResult))
                .catch(() => undefined); // cancelled by a newer change, or failed: keep the last answer
        }, 300);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [url, adType, locale, values]);

    const set = (key: string, value: unknown) => setValues((current) => change(form.fields, current, key, value));
    const problems = result === null ? 0 : Object.keys(result.errors).length;

    return (
        <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
            <div className="flex flex-wrap items-end gap-3">
                <label className="flex flex-col gap-1 text-sm">
                    <span className="font-medium">{t('ui.common.language')}</span>
                    <select value={locale} onChange={(e) => setLocale(e.target.value)} className={inputClass}>
                        {app.locales.map((l) => (
                            <option key={l.code} value={l.code} lang={l.code}>
                                {l.name}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="flex flex-col gap-1 text-sm">
                    <span className="font-medium">{t('catalogue.preview.ad_type')}</span>
                    <select value={adType} onChange={(e) => setAdType(e.target.value)} className={inputClass}>
                        {form.ad_types.map((type) => (
                            <option key={type} value={type}>
                                {t(`catalogue.categories.ad_types.${type}`)}
                            </option>
                        ))}
                    </select>
                </label>
                <button type="button" onClick={() => setValues({})} className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-medium shadow-xs hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800">
                    {t('catalogue.preview.clear')}
                </button>
                <p role="status" className="text-sm">
                    {result === null ? t('catalogue.preview.checking') : result.valid ? t('catalogue.preview.ready') : t('catalogue.preview.problems', { count: problems })}
                </p>
            </div>

            <p className="text-sm text-slate-600 dark:text-slate-400">{t('catalogue.preview.fixed_fields')}</p>

            <div lang={locale} className="space-y-6">
                {form.fields.length === 0 && <p className="text-sm text-slate-500">{t('catalogue.categories.no_fields')}</p>}
                {sections(form.fields, result?.visible ?? null).map((section) => (
                    <fieldset key={section.group} className="space-y-4">
                        <legend lang={app.locale} className="mb-2 text-sm font-semibold tracking-wide text-slate-500 uppercase">
                            {t(`catalogue.groups.${section.group}`)}
                        </legend>
                        {section.fields.map((field) => (
                            <PreviewInput
                                key={field.key}
                                field={field}
                                locale={locale}
                                values={values}
                                required={result?.required.includes(field.key) ?? false}
                                error={result?.errors[field.key]}
                                onChange={(value) => set(field.key, value)}
                            />
                        ))}
                    </fieldset>
                ))}
            </div>

            {result !== null && (
                <details className="text-sm">
                    <summary className="cursor-pointer">{t('catalogue.preview.stored')}</summary>
                    <pre className="mt-2 overflow-x-auto rounded-lg bg-slate-100 p-3 font-mono text-xs dark:bg-slate-800">{JSON.stringify(result.values, null, 2)}</pre>
                </details>
            )}
        </section>
    );
}

type InputProps = {
    field: PreviewField;
    locale: string;
    values: Record<string, unknown>;
    required: boolean;
    error?: string;
    onChange: (value: unknown) => void;
};

function PreviewInput({ field, locale, values, required, error, onChange }: InputProps) {
    const t = useT();
    const id = useId();
    const value = values[field.key];
    const aria = { 'aria-invalid': error ? true : undefined, 'aria-describedby': error ? `${id}-error` : undefined };
    const label = text(field.labels, locale);
    const options = optionsFor(field, values);
    const units = field.units;

    let control;
    switch (field.type) {
        case 'select':
        case 'dependent_select':
            control = (
                <select id={id} value={typeof value === 'string' ? value : ''} onChange={(e) => onChange(e.target.value)} className={inputClass} {...aria}>
                    <option value="">
                        {field.depends_on !== null && options.length === 0 ? t('catalogue.preview.choose_parent') : t('catalogue.preview.choose')}
                    </option>
                    {options.map((o) => (
                        <option key={o.value} value={o.value}>
                            {text(o.labels, locale)}
                        </option>
                    ))}
                </select>
            );
            break;
        case 'multiselect': {
            const chosen = Array.isArray(value) ? (value as string[]) : [];
            control = (
                <div id={id} role="group" aria-label={label} className="flex flex-wrap gap-x-4 gap-y-1" {...aria}>
                    {options.map((o) => (
                        <label key={o.value} className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                checked={chosen.includes(o.value)}
                                onChange={(e) => onChange(e.target.checked ? [...chosen, o.value] : chosen.filter((v) => v !== o.value))}
                            />
                            {text(o.labels, locale)}
                        </label>
                    ))}
                </div>
            );
            break;
        }
        case 'boolean':
            control = (
                <select
                    id={id}
                    value={value === true ? 'yes' : value === false ? 'no' : ''}
                    onChange={(e) => onChange(e.target.value === '' ? null : e.target.value === 'yes')}
                    className={inputClass}
                    {...aria}
                >
                    <option value="">{t('catalogue.preview.choose')}</option>
                    <option value="yes">{t('catalogue.yes')}</option>
                    <option value="no">{t('catalogue.no')}</option>
                </select>
            );
            break;
        case 'integer':
        case 'decimal':
        case 'year': {
            const several = units.length > 1;
            const current = several && value !== null && typeof value === 'object' ? (value as { value?: string; unit?: string }) : { value: (value as string) ?? '', unit: units[0]?.key };
            control = (
                <div className="flex gap-2">
                    <input
                        id={id}
                        inputMode={field.type === 'decimal' ? 'decimal' : 'numeric'}
                        value={current.value ?? ''}
                        onChange={(e) => onChange(several ? { value: e.target.value, unit: current.unit } : e.target.value)}
                        className={inputClass}
                        {...aria}
                    />
                    {several ? (
                        <select
                            aria-label={t('fields.units')}
                            value={current.unit}
                            onChange={(e) => onChange({ value: current.value, unit: e.target.value })}
                            className="rounded-lg border border-slate-300 bg-white px-2 dark:border-slate-700 dark:bg-slate-900"
                        >
                            {units.map((u) => (
                                <option key={u.key} value={u.key}>
                                    {text(u.labels, locale)}
                                </option>
                            ))}
                        </select>
                    ) : (
                        units[0] && <span className="self-center text-sm text-slate-600 dark:text-slate-400">{text(units[0].labels, locale)}</span>
                    )}
                </div>
            );
            break;
        }
        case 'date':
            control = <input id={id} type="date" value={(value as string) ?? ''} onChange={(e) => onChange(e.target.value)} className={inputClass} {...aria} />;
            break;
        case 'location': {
            const point = (value as { lat?: string; lng?: string } | undefined) ?? {};
            control = (
                <div className="flex gap-2">
                    <input
                        id={id}
                        inputMode="decimal"
                        placeholder={t('fields.lat')}
                        aria-label={t('fields.lat')}
                        value={point.lat ?? ''}
                        onChange={(e) => onChange({ ...point, lat: e.target.value })}
                        className={inputClass}
                        {...aria}
                    />
                    <input
                        inputMode="decimal"
                        placeholder={t('fields.lng')}
                        aria-label={t('fields.lng')}
                        value={point.lng ?? ''}
                        onChange={(e) => onChange({ ...point, lng: e.target.value })}
                        className={inputClass}
                    />
                </div>
            );
            break;
        }
        default:
            control = <input id={id} value={(value as string) ?? ''} onChange={(e) => onChange(e.target.value)} className={inputClass} {...aria} />;
    }

    return (
        <div className="space-y-1">
            <label htmlFor={id} className="block text-sm font-medium">
                {label}
                {required && (
                    <span className="text-red-700 dark:text-red-400" aria-label={t('catalogue.preview.required')}>
                        {' '}
                        *
                    </span>
                )}
                {field.private && <span className="ms-2 rounded bg-slate-200 px-1.5 text-xs font-normal dark:bg-slate-700">{t('catalogue.preview.private')}</span>}
            </label>
            {control}
            {field.help && <p className="text-sm text-slate-600 dark:text-slate-400">{text(field.help, locale)}</p>}
            {error && (
                <p id={`${id}-error`} role="alert" className="text-sm text-red-700 dark:text-red-400">
                    {error}
                </p>
            )}
        </div>
    );
}
