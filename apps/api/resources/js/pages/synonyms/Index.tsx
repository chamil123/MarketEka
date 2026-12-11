import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { buttonClass, choices, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Synonym = {
    id: number;
    url: string;
    term: string;
    equivalents: string[];
    scope: string;
    status: string;
};

type Props = {
    synonyms: TablePage<Synonym>;
    query: TableQuery;
    scopes: string[];
    urls: { create: string };
};

/** The search synonym dictionary (K-3-04): its groups, by kind; each opens to change it. */
export default function SynonymsIndex({ synonyms, query, scopes, urls }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('catalogue.synonyms.title')} />
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-2xl font-semibold">{t('catalogue.synonyms.title')}</h1>
                <Link href={urls.create} className={buttonClass}>
                    {t('catalogue.synonyms.add')}
                </Link>
            </div>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('catalogue.synonyms.intro')}</p>

            <DataTable
                prop="synonyms"
                rowHref={(row) => row.url}
                caption={t('catalogue.synonyms.title')}
                page={synonyms}
                query={query}
                defaults={{ sort: 'term', direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('catalogue.synonyms.search')}
                filters={[
                    { key: 'scope', label: t('catalogue.synonyms.scope'), type: 'select', options: choices(t, 'catalogue.synonyms.scopes', scopes) },
                    { key: 'status', label: t('ui.accounts.status'), type: 'select', options: choices(t, 'catalogue.synonyms.statuses', ['active', 'retired']) },
                ]}
                columns={[
                    {
                        key: 'term',
                        label: t('fields.term'),
                        sort: 'term',
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.term}
                            </Link>
                        ),
                    },
                    { key: 'equivalents', label: t('fields.equivalents'), className: 'max-w-xl text-sm', render: (row) => row.equivalents.join(', ') },
                    { key: 'scope', label: t('catalogue.synonyms.scope'), render: (row) => t(`catalogue.synonyms.scopes.${row.scope}`) },
                    { key: 'status', label: t('ui.accounts.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`catalogue.synonyms.statuses.${row.status}`)}</Badge> },
                ]}
            />
        </>
    );
}
