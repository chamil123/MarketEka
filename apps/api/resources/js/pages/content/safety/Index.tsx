import { Head, Link } from '@inertiajs/react';
import DataTable from '@/kit/DataTable';
import { linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: number;
    key: string;
    title: string;
    used_by: string;
    status: string;
    updated_at: string | null;
    url: string;
};

type Props = {
    notices: TablePage<Row>;
    query: TableQuery;
};

/** The safety advice for each kind of ad (K-4-21, ADM-05): each topic opens to change its words. */
export default function SafetyIndex({ notices, query }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('content.safety.title')} />
            <h1 className="text-2xl font-semibold">{t('content.safety.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('content.safety.intro')}</p>

            <DataTable
                prop="notices"
                rowHref={(row) => row.url}
                caption={t('content.safety.title')}
                page={notices}
                query={query}
                defaults={{ sort: 'key', direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('content.safety.search')}
                columns={[
                    {
                        key: 'title',
                        label: t('content.page_title'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.title || row.key}
                            </Link>
                        ),
                    },
                    { key: 'key', label: t('content.safety.key'), sort: 'key', className: 'font-mono text-sm' },
                    { key: 'used_by', label: t('content.safety.used_by') },
                    { key: 'updated_at', label: t('content.updated'), sort: 'updated', render: (row) => row.updated_at ?? '—' },
                ]}
            />
        </>
    );
}
