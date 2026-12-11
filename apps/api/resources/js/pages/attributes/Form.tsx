import { Head, Link, useForm } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { buttonClass, choices, fieldLabel, linkClass, NUMERIC_TYPES } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Attribute = {
    id: number;
    key: string;
    type: string;
    label_en: string;
    label_si: string;
    label_ta: string;
    help_en: string | null;
    help_si: string | null;
    help_ta: string | null;
    group: string;
    units: string[];
    min: number | string | null;
    max: number | string | null;
    depends_on: { id: number; key: string; label: string } | null;
    visible_when: Record<string, string[]> | null;
    is_private: boolean;
    is_fixed: boolean;
    status: string;
    has_options: boolean;
    categories: { id: number; key: string; name: string; url: string }[];
};

type OptionRow = {
    id: number;
    url: string;
    value: string;
    label_en: string;
    label_si: string;
    label_ta: string;
    parent: string | null;
    aliases: string[];
    position: number;
    status: string;
};

type Props = {
    /** Null when making a new field. */
    attribute: Attribute | null;
    options?: TablePage<OptionRow> | null;
    query?: TableQuery;
    parentOptions?: { value: string; label: string }[];
    choices: {
        groups: string[];
        statuses: string[];
        types?: string[];
        parents?: { id: number; key: string; label: string }[];
        units?: { key: string; label: string }[];
    };
    urls: { submit: string; back: string; add_option?: string | null; depends_on?: string | null };
};

export default function AttributeForm({ attribute, options, query, parentOptions = [], choices: lists, urls }: Props) {
    const t = useT();
    const form = useForm({
        key: '',
        type: 'select',
        depends_on_attribute_id: null as string | null,
        units: [] as string[],
        label_en: attribute?.label_en ?? '',
        label_si: attribute?.label_si ?? '',
        label_ta: attribute?.label_ta ?? '',
        help_en: attribute?.help_en ?? '',
        help_si: attribute?.help_si ?? '',
        help_ta: attribute?.help_ta ?? '',
        group: attribute?.group ?? 'details',
        min: attribute?.min === null || attribute?.min === undefined ? '' : String(attribute.min),
        max: attribute?.max === null || attribute?.max === undefined ? '' : String(attribute.max),
        is_private: attribute?.is_private ?? false,
        status: attribute?.status ?? 'active',
    });

    const type = attribute?.type ?? form.data.type;
    const numeric = NUMERIC_TYPES.includes(type);
    const title = attribute === null ? t('catalogue.attributes.new') : attribute.label_en;

    const created: Field[] =
        attribute !== null
            ? []
            : [
                  { name: 'key', label: fieldLabel(t, 'key'), width: 'half', maxLength: 48, help: `${t('catalogue.attributes.key_help')} ${t('catalogue.unchangeable')}.` },
                  { name: 'type', label: fieldLabel(t, 'type'), type: 'select', width: 'half', options: choices(t, 'catalogue.types', lists.types ?? []), help: t('catalogue.unchangeable') },
              ];
    const dependsOn: Field[] =
        attribute === null && form.data.type === 'dependent_select'
            ? [
                  {
                      name: 'depends_on_attribute_id',
                      label: fieldLabel(t, 'depends_on_attribute_id'),
                      type: 'select',
                      empty: t('catalogue.none'),
                      options: (lists.parents ?? []).map((p) => ({ value: String(p.id), label: `${p.label} (${p.key})` })),
                      help: t('catalogue.attributes.depends_help'),
                  },
              ]
            : [];
    const units: Field[] =
        attribute === null
            ? [
                  {
                      name: 'units',
                      label: fieldLabel(t, 'units'),
                      type: 'checkboxes',
                      options: (lists.units ?? []).map((u) => ({ value: u.key, label: u.label })),
                      help: t('catalogue.attributes.units_help'),
                  },
              ]
            : [];
    const status: Field[] =
        attribute === null
            ? []
            : [{ name: 'status', label: fieldLabel(t, 'status'), type: 'select', width: 'half', options: choices(t, 'catalogue.statuses', lists.statuses), help: t('catalogue.status_help') }];
    const range: Field[] = numeric
        ? [
              { name: 'min', label: fieldLabel(t, 'min'), width: 'half', inputMode: 'numeric', help: t('catalogue.attributes.range_help') },
              { name: 'max', label: fieldLabel(t, 'max'), width: 'half' },
          ]
        : [];

    const fields: Field[] = [
        ...created,
        ...dependsOn,
        ...units,
        { name: 'names', label: t('catalogue.names'), type: 'heading' },
        { name: 'label_en', label: fieldLabel(t, 'label_en'), width: 'third', lang: 'en', maxLength: 96 },
        { name: 'label_si', label: fieldLabel(t, 'label_si'), width: 'third', lang: 'si', maxLength: 96 },
        { name: 'label_ta', label: fieldLabel(t, 'label_ta'), width: 'third', lang: 'ta', maxLength: 96 },
        { name: 'help_en', label: fieldLabel(t, 'help_en'), type: 'textarea', width: 'third', lang: 'en', maxLength: 300, help: t('catalogue.attributes.help_help') },
        { name: 'help_si', label: fieldLabel(t, 'help_si'), type: 'textarea', width: 'third', lang: 'si', maxLength: 300 },
        { name: 'help_ta', label: fieldLabel(t, 'help_ta'), type: 'textarea', width: 'third', lang: 'ta', maxLength: 300 },
        { name: 'rules', label: t('catalogue.categories.rules'), type: 'heading' },
        { name: 'group', label: fieldLabel(t, 'group'), type: 'select', width: 'half', options: choices(t, 'catalogue.groups', lists.groups) },
        ...status,
        ...range,
        { name: 'is_private', label: fieldLabel(t, 'is_private'), type: 'checkbox', help: t('catalogue.attributes.private_help') },
    ];

    return (
        <>
            <Head title={title} />
            <Link href={urls.back} className="text-sm underline">
                {t('catalogue.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{title}</h1>

            {attribute !== null && (
                <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                    <dt className="text-slate-600 dark:text-slate-400">{fieldLabel(t, 'key')}</dt>
                    <dd className="font-mono">{attribute.key}</dd>
                    <dt className="text-slate-600 dark:text-slate-400">{fieldLabel(t, 'type')}</dt>
                    <dd>{t(`catalogue.types.${attribute.type}`)}</dd>
                    {attribute.units.length > 0 && (
                        <>
                            <dt className="text-slate-600 dark:text-slate-400">{fieldLabel(t, 'units')}</dt>
                            <dd>{attribute.units.join(', ')}</dd>
                        </>
                    )}
                    {attribute.depends_on !== null && urls.depends_on && (
                        <dd className="col-span-2">
                            <Link href={urls.depends_on} className={linkClass}>
                                {t('catalogue.attributes.depends_on', { name: attribute.depends_on.label })}
                            </Link>
                        </dd>
                    )}
                    {attribute.visible_when !== null && <dd className="col-span-2 text-slate-600 dark:text-slate-400">{t('catalogue.attributes.visible_when')}</dd>}
                    {attribute.is_fixed && <dd className="col-span-2 text-slate-600 dark:text-slate-400">{t('catalogue.attributes.fixed_field')}</dd>}
                </dl>
            )}

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder
                    form={form}
                    fields={fields}
                    submitLabel={attribute === null ? t('catalogue.create') : t('catalogue.save')}
                    onSubmit={() => form.post(urls.submit, { preserveScroll: true })}
                />
            </section>

            {attribute !== null && (
                <section className="space-y-2">
                    <h2 className="text-lg font-semibold">{t('catalogue.attributes.used_in')}</h2>
                    {attribute.categories.length === 0 ? (
                        <p className="text-sm text-slate-600 dark:text-slate-400">{t('catalogue.attributes.unused')}</p>
                    ) : (
                        <ul className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                            {attribute.categories.map((c) => (
                                <li key={c.id}>
                                    <Link href={c.url} className={linkClass}>
                                        {c.name}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}

            {attribute !== null && options && query && (
                <section className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-lg font-semibold">{t('catalogue.attributes.options')}</h2>
                        {urls.add_option && (
                            <Link href={urls.add_option} className={buttonClass}>
                                {t('catalogue.attributes.add_option')}
                            </Link>
                        )}
                    </div>
                    <DataTable
                        prop="options"
                        rowHref={(row) => row.url}
                        caption={t('catalogue.attributes.options')}
                        page={options}
                        query={query}
                        defaults={{ sort: 'position', direction: 'asc' }}
                        rowKey={(row) => row.id}
                        searchLabel={t('ui.common.search')}
                        filters={[
                            ...(parentOptions.length > 0
                                ? [{ key: 'parent', label: t('catalogue.options.parent'), type: 'select' as const, options: parentOptions, allLabel: t('catalogue.options.all_parents') }]
                                : []),
                            { key: 'status', label: t('catalogue.options.columns.status'), type: 'select', options: choices(t, 'catalogue.statuses', lists.statuses) },
                        ]}
                        columns={[
                            {
                                key: 'label',
                                label: t('catalogue.options.columns.label'),
                                sort: 'label',
                                render: (row) => (
                                    <div>
                                        <Link href={row.url} className={linkClass}>
                                            {row.label_en}
                                        </Link>
                                        <div className="text-xs text-slate-600 dark:text-slate-400">
                                            <span lang="si">{row.label_si}</span> · <span lang="ta">{row.label_ta}</span>
                                        </div>
                                    </div>
                                ),
                            },
                            { key: 'value', label: t('catalogue.options.columns.value'), className: 'font-mono text-xs' },
                            ...(parentOptions.length > 0 ? [{ key: 'parent', label: t('catalogue.options.columns.parent'), render: (row: OptionRow) => row.parent ?? '' }] : []),
                            { key: 'position', label: t('catalogue.options.columns.position'), sort: 'position' },
                            { key: 'status', label: t('catalogue.options.columns.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`catalogue.statuses.${row.status}`)}</Badge> },
                        ]}
                    />
                </section>
            )}
        </>
    );
}
