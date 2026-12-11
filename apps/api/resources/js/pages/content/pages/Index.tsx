import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { buttonClass, choices, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: number;
    key: string;
    group: string;
    title: string;
    position: number;
    status: string;
    updated_at: string | null;
    url: string;
};

type Props = {
    pages: TablePage<Row>;
    query: TableQuery;
    groups: string[];
    urls: { create: string };
};

/** The help pages and the about page (K-4-21, ADM-05): each opens to change its texts. */
export default function PagesIndex({ pages, query, groups, urls }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('content.pages.title')} />
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-2xl font-semibold">{t('content.pages.title')}</h1>
                <Link href={urls.create} className={buttonClass}>
                    {t('content.pages.add')}
                </Link>
            </div>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('content.pages.intro')}</p>

            <DataTable
                prop="pages"
                rowHref={(row) => row.url}
                caption={t('content.pages.title')}
                page={pages}
                query={query}
                defaults={{ sort: 'position', direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('content.pages.search')}
                filters={[
                    { key: 'group', label: t('content.pages.group'), type: 'select', options: choices(t, 'content.pages.groups', groups) },
                    { key: 'status', label: t('content.status'), type: 'select', options: choices(t, 'content.statuses', ['active', 'retired']) },
                ]}
                columns={[
                    { key: 'position', label: t('content.pages.position'), sort: 'position' },
                    {
                        key: 'title',
                        label: t('content.page_title'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.title}
                            </Link>
                        ),
                    },
                    { key: 'key', label: t('content.pages.key'), className: 'font-mono text-sm' },
                    { key: 'group', label: t('content.pages.group'), render: (row) => t(`content.pages.groups.${row.group}`) },
                    { key: 'status', label: t('content.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`content.statuses.${row.status}`)}</Badge> },
                    { key: 'updated_at', label: t('content.updated'), sort: 'updated', render: (row) => row.updated_at ?? '—' },
                ]}
            />
        </>
    );
}
