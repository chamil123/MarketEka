import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { choices, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Place = {
    id: number;
    url: string;
    slug: string;
    level: string;
    name_en: string;
    name_si: string;
    name_ta: string;
    parent: string | null;
    aliases: string[];
    status: string;
    children: number;
};

type Props = {
    places: TablePage<Place>;
    query: TableQuery;
    districts: { slug: string; name: string }[];
    levels: string[];
    statuses: string[];
};

export default function PlacesIndex({ places, query, districts, levels, statuses }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('catalogue.places.title')} />
            <h1 className="text-2xl font-semibold">{t('catalogue.places.title')}</h1>

            <DataTable
                prop="places"
                rowHref={(row) => row.url}
                caption={t('catalogue.places.title')}
                page={places}
                query={query}
                defaults={{ sort: 'name', direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('catalogue.places.search')}
                filters={[
                    { key: 'level', label: t('catalogue.places.level'), type: 'select', options: choices(t, 'catalogue.places.levels', levels) },
                    { key: 'district', label: t('catalogue.places.district'), type: 'select', options: districts.map((d) => ({ value: d.slug, label: d.name })) },
                    { key: 'status', label: t('ui.accounts.status'), type: 'select', options: choices(t, 'catalogue.statuses', statuses) },
                ]}
                columns={[
                    {
                        key: 'name',
                        label: t('ui.accounts.name'),
                        sort: 'name',
                        render: (row) => (
                            <div>
                                <Link href={row.url} className={linkClass}>
                                    {row.name_en}
                                </Link>
                                <div className="text-xs text-slate-600 dark:text-slate-400">
                                    <span lang="si">{row.name_si}</span> · <span lang="ta">{row.name_ta}</span>
                                </div>
                            </div>
                        ),
                    },
                    { key: 'level', label: t('catalogue.places.level'), render: (row) => t(`catalogue.places.levels.${row.level}`) },
                    { key: 'parent', label: t('catalogue.places.inside'), render: (row) => row.parent ?? '' },
                    { key: 'aliases', label: t('fields.aliases'), className: 'max-w-xs text-xs', render: (row) => row.aliases.join(', ') },
                    { key: 'slug', label: t('fields.slug'), sort: 'slug', className: 'font-mono text-xs' },
                    { key: 'status', label: t('ui.accounts.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`catalogue.statuses.${row.status}`)}</Badge> },
                ]}
            />
        </>
    );
}
