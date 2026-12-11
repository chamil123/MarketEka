import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { buttonClass, choices, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Attribute = {
    id: number;
    url: string;
    key: string;
    type: string;
    label_en: string;
    label_si: string;
    label_ta: string;
    group: string;
    status: string;
    options: number;
    categories: number;
};

type Props = {
    attributes: TablePage<Attribute>;
    query: TableQuery;
    types: string[];
    groups: string[];
    statuses: string[];
    create: string;
};

export default function AttributesIndex({ attributes, query, types, groups, statuses, create }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('catalogue.attributes.title')} />
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-2xl font-semibold">{t('catalogue.attributes.title')}</h1>
                <Link href={create} className={buttonClass}>
                    {t('catalogue.attributes.new')}
                </Link>
            </div>

            <DataTable
                prop="attributes"
                rowHref={(row) => row.url}
                caption={t('catalogue.attributes.title')}
                page={attributes}
                query={query}
                defaults={{ sort: 'key', direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('catalogue.attributes.search')}
                filters={[
                    { key: 'type', label: t('catalogue.attributes.columns.type'), type: 'select', options: choices(t, 'catalogue.types', types) },
                    { key: 'group', label: t('catalogue.attributes.columns.group'), type: 'select', options: choices(t, 'catalogue.groups', groups) },
                    { key: 'status', label: t('catalogue.attributes.columns.status'), type: 'select', options: choices(t, 'catalogue.statuses', statuses) },
                ]}
                columns={[
                    {
                        key: 'key',
                        label: t('catalogue.attributes.columns.key'),
                        sort: 'key',
                        className: 'font-mono text-xs',
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.key}
                            </Link>
                        ),
                    },
                    {
                        key: 'label',
                        label: t('catalogue.attributes.columns.label'),
                        sort: 'label',
                        render: (row) => (
                            <div>
                                {row.label_en}
                                <div className="text-xs text-slate-600 dark:text-slate-400">
                                    <span lang="si">{row.label_si}</span> · <span lang="ta">{row.label_ta}</span>
                                </div>
                            </div>
                        ),
                    },
                    { key: 'type', label: t('catalogue.attributes.columns.type'), render: (row) => t(`catalogue.types.${row.type}`) },
                    { key: 'group', label: t('catalogue.attributes.columns.group'), render: (row) => t(`catalogue.groups.${row.group}`) },
                    { key: 'options', label: t('catalogue.attributes.columns.options') },
                    { key: 'categories', label: t('catalogue.attributes.columns.categories') },
                    { key: 'status', label: t('catalogue.attributes.columns.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`catalogue.statuses.${row.status}`)}</Badge> },
                ]}
            />
        </>
    );
}
