import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { buttonClass, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: number;
    kind: string;
    version: number;
    status: 'draft' | 'published';
    title_en: string;
    published_at: string | null;
    updated_at: string | null;
    url: string;
};

type Props = {
    documents: TablePage<Row>;
    query: TableQuery;
    kinds: string[];
    create: { kind: string; url: string }[];
};

/** The terms of use and the privacy notice, every version (K-1-13). */
export default function LegalIndex({ documents, query, kinds, create }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('legal.title')} />
            <h1 className="text-2xl font-semibold">{t('legal.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('legal.intro')}</p>

            <div className="flex flex-wrap gap-2">
                {create.map((item) => (
                    <Link key={item.kind} href={item.url} className={buttonClass}>
                        {t('legal.new', { kind: t(`legal.kinds.${item.kind}`) })}
                    </Link>
                ))}
            </div>

            <DataTable
                prop="documents"
                rowHref={(row) => row.url}
                caption={t('legal.title')}
                page={documents}
                query={query}
                defaults={{ sort: 'updated_at', direction: 'desc' }}
                rowKey={(row) => row.id}
                searchLabel={t('legal.search')}
                filters={[
                    { key: 'kind', label: t('legal.columns.kind'), type: 'select', options: kinds.map((k) => ({ value: k, label: t(`legal.kinds.${k}`) })) },
                    {
                        key: 'status',
                        label: t('legal.columns.status'),
                        type: 'select',
                        options: ['draft', 'published'].map((s) => ({ value: s, label: t(`legal.statuses.${s}`) })),
                    },
                ]}
                columns={[
                    {
                        key: 'kind',
                        label: t('legal.columns.kind'),
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {t(`legal.kinds.${row.kind}`)}
                            </Link>
                        ),
                    },
                    { key: 'version', label: t('legal.columns.version'), sort: 'version' },
                    { key: 'status', label: t('legal.columns.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`legal.statuses.${row.status}`)}</Badge> },
                    { key: 'title_en', label: t('legal.columns.title'), className: 'font-medium' },
                    { key: 'published_at', label: t('legal.columns.published_at'), render: (row) => row.published_at ?? '—' },
                    { key: 'updated_at', label: t('legal.columns.updated_at'), sort: 'updated_at', render: (row) => row.updated_at ?? '—' },
                ]}
            />
        </>
    );
}
