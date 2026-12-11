import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { buttonClass, choices, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Category = {
    id: number;
    url: string;
    key: string;
    slug: string;
    depth: number;
    name_en: string;
    name_si: string;
    name_ta: string;
    status: string;
    ad_types: string[];
    fields: number;
};

type Props = {
    categories: TablePage<Category>;
    query: TableQuery;
    tops: { id: number; key: string; name: string }[];
    statuses: string[];
    create: string;
};

export default function CategoriesIndex({ categories, query, tops, statuses, create }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('catalogue.categories.title')} />
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-2xl font-semibold">{t('catalogue.categories.title')}</h1>
                <Link href={create} className={buttonClass}>
                    {t('catalogue.categories.new')}
                </Link>
            </div>

            <DataTable
                prop="categories"
                rowHref={(row) => row.url}
                caption={t('catalogue.categories.title')}
                page={categories}
                query={query}
                defaults={{ sort: null, direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('catalogue.categories.search')}
                filters={[
                    { key: 'top', label: t('catalogue.categories.top'), type: 'select', options: tops.map((c) => ({ value: c.key, label: c.name })) },
                    { key: 'status', label: t('catalogue.categories.columns.status'), type: 'select', options: choices(t, 'catalogue.statuses', statuses) },
                ]}
                columns={[
                    {
                        key: 'name',
                        label: t('catalogue.categories.columns.name'),
                        render: (row) => (
                            <div className={row.depth > 0 ? 'ps-6' : 'font-semibold'}>
                                <Link href={row.url} className={linkClass}>
                                    {row.name_en}
                                </Link>
                                <div className="text-xs font-normal text-slate-600 dark:text-slate-400">
                                    <span lang="si">{row.name_si}</span> · <span lang="ta">{row.name_ta}</span>
                                </div>
                            </div>
                        ),
                    },
                    { key: 'key', label: t('catalogue.categories.columns.key'), className: 'font-mono text-xs' },
                    { key: 'ad_types', label: t('catalogue.categories.columns.ad_types'), render: (row) => row.ad_types.map((a) => t(`catalogue.categories.ad_types.${a}`)).join(', ') },
                    { key: 'fields', label: t('catalogue.categories.columns.fields') },
                    { key: 'status', label: t('catalogue.categories.columns.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`catalogue.statuses.${row.status}`)}</Badge> },
                ]}
            />
        </>
    );
}
