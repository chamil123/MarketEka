import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { choices, fieldLabel } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

type Option = {
    id: number;
    value: string;
    label_en: string;
    label_si: string;
    label_ta: string;
    parent: { value: string; label: string } | null;
    aliases: string[];
    position: number;
    status: string;
};

type Props = {
    attribute: { id: number; key: string; label: string; depends_on: { id: number; key: string; label: string } | null };
    /** Null when adding an option. */
    option: Option | null;
    parentOptions: { value: string; label: string }[];
    statuses: string[];
    urls: { submit: string; back: string };
};

export default function OptionForm({ attribute, option, parentOptions, statuses, urls }: Props) {
    const t = useT();
    const form = useForm({
        value: '',
        parent: null as string | null,
        label_en: option?.label_en ?? '',
        label_si: option?.label_si ?? '',
        label_ta: option?.label_ta ?? '',
        aliases: option?.aliases ?? [],
        position: option === null ? '' : String(option.position),
        status: option?.status ?? 'active',
    });
    const title = option === null ? t('catalogue.options.new_title', { field: attribute.label }) : `${option.label_en} (${attribute.label})`;
    const dependent = attribute.depends_on !== null;

    const fields: Field[] = [
        ...(option === null
            ? [
                  ...(dependent
                      ? [{ name: 'parent', label: t('catalogue.options.parent'), type: 'select' as const, empty: t('catalogue.none'), options: parentOptions }]
                      : []),
                  {
                      name: 'value',
                      label: fieldLabel(t, 'value'),
                      maxLength: 64,
                      help: `${t('catalogue.options.value_help')} ${dependent ? t('catalogue.options.value_prefix_help') : ''} ${t('catalogue.unchangeable')}.`,
                  },
              ]
            : []),
        { name: 'label_en', label: fieldLabel(t, 'label_en'), width: 'third', lang: 'en', maxLength: 96 },
        { name: 'label_si', label: fieldLabel(t, 'label_si'), width: 'third', lang: 'si', maxLength: 96 },
        { name: 'label_ta', label: fieldLabel(t, 'label_ta'), width: 'third', lang: 'ta', maxLength: 96 },
        { name: 'aliases', label: fieldLabel(t, 'aliases'), type: 'lines', help: t('catalogue.lines_help') },
        { name: 'position', label: fieldLabel(t, 'position'), type: 'number', width: 'half' },
        ...(option !== null
            ? [{ name: 'status', label: fieldLabel(t, 'status'), type: 'select' as const, width: 'half' as const, options: choices(t, 'catalogue.statuses', statuses), help: t('catalogue.status_help') }]
            : []),
    ];

    return (
        <>
            <Head title={title} />
            <Link href={urls.back} className="text-sm underline">
                {t('catalogue.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{title}</h1>
            {option !== null && (
                <p className="text-sm">
                    <span className="font-mono">{option.value}</span>
                    {option.parent !== null && ` · ${t('catalogue.options.parent')}: ${option.parent.label}`}
                </p>
            )}

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder
                    form={form}
                    fields={fields}
                    submitLabel={option === null ? t('catalogue.create') : t('catalogue.save')}
                    onSubmit={() => form.post(urls.submit)}
                />
            </section>
        </>
    );
}
