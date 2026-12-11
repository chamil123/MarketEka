import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder, { type Field as FormField } from '@/kit/FormBuilder';
import { choices, fieldLabel, linkClass, NUMERIC_TYPES } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

type Field = {
    id: number;
    attribute_key: string;
    label: string;
    type: string;
    group: string;
    required_for_types: string[];
    is_filterable: boolean;
    is_sortable: boolean;
    show_on_card: boolean;
    validation: { min?: number | string; max?: number | string } | null;
    status: string;
};

type Props = {
    category: { id: number; name: string; allowed_ad_types: string[] };
    field: Field;
    choices: { groups: string[]; statuses: string[] };
    urls: { submit: string; attribute: string; back: string };
};

export default function CategoryField({ category, field, choices: options, urls }: Props) {
    const t = useT();
    const numeric = NUMERIC_TYPES.includes(field.type);
    const form = useForm({
        group: field.group,
        required_for_types: field.required_for_types,
        is_filterable: field.is_filterable,
        is_sortable: field.is_sortable,
        show_on_card: field.show_on_card,
        min: field.validation?.min === undefined ? '' : String(field.validation.min),
        max: field.validation?.max === undefined ? '' : String(field.validation.max),
        status: field.status,
    });
    const title = t('catalogue.field.title', { field: field.label, category: category.name });

    const fields: FormField[] = [
        { name: 'group', label: fieldLabel(t, 'group'), type: 'select', width: 'half', options: choices(t, 'catalogue.groups', options.groups) },
        { name: 'status', label: fieldLabel(t, 'status'), type: 'select', width: 'half', options: choices(t, 'catalogue.statuses', options.statuses) },
        {
            name: 'required_for_types',
            label: fieldLabel(t, 'required_for_types'),
            type: 'checkboxes',
            options: choices(t, 'catalogue.categories.ad_types', category.allowed_ad_types),
            help: t('catalogue.field.required_help'),
        },
        { name: 'is_filterable', label: fieldLabel(t, 'is_filterable'), type: 'checkbox', width: 'third' },
        { name: 'is_sortable', label: fieldLabel(t, 'is_sortable'), type: 'checkbox', width: 'third' },
        { name: 'show_on_card', label: fieldLabel(t, 'show_on_card'), type: 'checkbox', width: 'third', help: t('catalogue.field.card_help') },
        ...(numeric
            ? [
                  { name: 'min', label: fieldLabel(t, 'min'), type: 'number' as const, width: 'half' as const, help: t('catalogue.field.range_help') },
                  { name: 'max', label: fieldLabel(t, 'max'), type: 'number' as const, width: 'half' as const },
              ]
            : []),
    ];

    return (
        <>
            <Head title={title} />
            <Link href={urls.back} className="text-sm underline">
                {t('catalogue.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{title}</h1>
            <p className="text-sm">
                <span className="font-mono">{field.attribute_key}</span> · {t(`catalogue.types.${field.type}`)} ·{' '}
                <Link href={urls.attribute} className={linkClass}>
                    {t('catalogue.field.edit_attribute')}
                </Link>
            </p>

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder
                    form={form}
                    fields={fields}
                    submitLabel={t('catalogue.save')}
                    onSubmit={() => form.post(urls.submit)}
                />
            </section>
        </>
    );
}
