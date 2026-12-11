import { Head, Link } from '@inertiajs/react';
import DataTable from '@/kit/DataTable';
import { linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    request: string;
    authority: string;
    reference: string;
    ad: string;
    ad_id: number;
    acted_at: string;
    by: string | null;
    ad_url: string;
    request_url: string;
};

type Props = {
    takedowns: TablePage<Row>;
    query: TableQuery;
    urls: { list: string };
};

/**
 * The takedown log (K-4-20, TRS-12): every ad taken down under a legal request, the latest first,
 * with the request, who sent it, and who took the ad down.
 */
export default function Takedowns({ takedowns, query, urls }: Props) {
    const t = useT();
    const label = (key: string) => t(`legal_requests.takedowns.columns.${key}`);

    return (
        <>
            <Head title={t('legal_requests.takedowns.title')} />
            <Link href={urls.list} className={linkClass}>
                {t('legal_requests.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{t('legal_requests.takedowns.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('legal_requests.takedowns.intro')}</p>

            {takedowns.total === 0 && <p className="text-sm">{t('legal_requests.takedowns.empty')}</p>}
            <DataTable
                prop="takedowns"
                caption={t('legal_requests.takedowns.title')}
                page={takedowns}
                query={query}
                defaults={{ sort: null, direction: 'desc' }}
                rowKey={(row) => `${row.request}-${row.ad_id}`}
                columns={[
                    { key: 'acted_at', label: label('acted_at') },
                    {
                        key: 'ad',
                        label: label('ad'),
                        render: (row) => (
                            <Link href={row.ad_url} className={`${linkClass} font-mono`}>
                                {row.ad}
                            </Link>
                        ),
                    },
                    {
                        key: 'request',
                        label: label('request'),
                        render: (row) => (
                            <Link href={row.request_url} className={linkClass}>
                                {row.reference}
                            </Link>
                        ),
                    },
                    { key: 'authority', label: label('authority') },
                    { key: 'by', label: label('by'), render: (row) => row.by ?? '—' },
                ]}
            />
        </>
    );
}
