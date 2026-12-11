import { Head, useForm, usePage } from '@inertiajs/react';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { useT } from '@/lib/useT';

type Setting = { key: string; type: 'integer' | 'boolean' | 'trilingual' | 'email'; min: number | null; max: number | null; default: unknown };

type Props = {
    settings: Setting[];
    /** Current values, flat: a trilingual setting as key_en, key_si and key_ta. */
    values: Record<string, unknown>;
    urls: { submit: string };
};

/** Settings (K-1-23): runtime configuration for administrators, audited. */
export default function Settings({ settings, values, urls }: Props) {
    const t = useT();
    const { app } = usePage().props;
    const form = useForm<Record<string, string | boolean>>(
        Object.fromEntries(Object.entries(values).map(([key, value]) => [key, typeof value === 'boolean' ? value : value === null || value === undefined ? '' : String(value)])),
    );

    const fields: Field[] = settings.flatMap((setting): Field[] => {
        const label = t(`settings.${setting.key}.label`);
        const help = t(`settings.${setting.key}.help`);
        if (setting.type === 'trilingual') {
            return [
                { name: `heading_${setting.key}`, label, type: 'heading' },
                ...app.locales.map(
                    (locale): Field => ({
                        name: `${setting.key}_${locale.code}`,
                        label: locale.name,
                        type: 'textarea',
                        lang: locale.code,
                        maxLength: setting.max ?? undefined,
                        width: 'third',
                        help: locale.code === 'en' ? `${help} ${t('ui.platform.notice_help')}` : undefined,
                    }),
                ),
            ];
        }
        if (setting.type === 'boolean') {
            return [{ name: setting.key, label, type: 'checkbox', help }];
        }
        if (setting.type === 'email') {
            return [{ name: setting.key, label, type: 'email', width: 'half', maxLength: setting.max ?? undefined, autoComplete: 'off', help }];
        }

        return [
            {
                name: setting.key,
                label,
                type: 'number',
                width: 'half',
                inputMode: 'numeric',
                help: `${help} ${t('ui.platform.default_value', { value: String(setting.default ?? t('ui.platform.none')) })}`,
            },
        ];
    });

    return (
        <>
            <Head title={t('ui.platform.settings_title')} />
            <h1 className="text-2xl font-semibold">{t('ui.platform.settings_title')}</h1>
            <p className="text-sm text-slate-600 dark:text-slate-400">{t('ui.platform.settings_help')}</p>
            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder form={form} fields={fields} submitLabel={t('catalogue.save')} onSubmit={() => form.post(urls.submit, { preserveScroll: true })} />
            </section>
        </>
    );
}
