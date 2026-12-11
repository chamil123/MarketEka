import { Head, Link } from '@inertiajs/react';
import Badge, { statusTone } from '@/kit/Badge';
import DataTable from '@/kit/DataTable';
import { buttonClass, choices, linkClass } from '@/lib/catalogue';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';

type Row = {
    id: number;
    key: string;
    rule_code: string | null;
    text: string;
    status: string;
    updated_at: string | null;
    url: string;
};

type Props = {
    replies: TablePage<Row>;
    query: TableQuery;
    rules: { value: string; label: string }[];
    urls: { create: string };
};

/** Moderators' canned replies (K-L-04), by rule: each opens to change its words in the three languages. */
export default function CannedRepliesIndex({ replies, query, rules, urls }: Props) {
    const t = useT();

    return (
        <>
            <Head title={t('content.replies.title')} />
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-2xl font-semibold">{t('content.replies.title')}</h1>
                <Link href={urls.create} className={buttonClass}>
                    {t('content.replies.add')}
                </Link>
            </div>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('content.replies.intro')}</p>

            <DataTable
                prop="replies"
                rowHref={(row) => row.url}
                caption={t('content.replies.title')}
                page={replies}
                query={query}
                defaults={{ sort: 'position', direction: 'asc' }}
                rowKey={(row) => row.id}
                searchLabel={t('content.replies.search')}
                filters={[
                    { key: 'rule', label: t('content.replies.rule'), type: 'select', options: [{ value: 'any', label: t('content.replies.any_rule') }, ...rules] },
                    { key: 'status', label: t('content.status'), type: 'select', options: choices(t, 'content.statuses', ['active', 'retired']) },
                ]}
                columns={[
                    {
                        key: 'text',
                        label: t('content.page_title'),
                        className: 'max-w-xl',
                        render: (row) => (
                            <Link href={row.url} className={linkClass}>
                                {row.text}
                            </Link>
                        ),
                    },
                    { key: 'rule_code', label: t('content.replies.rule'), className: 'font-mono', render: (row) => row.rule_code ?? t('content.replies.any_rule') },
                    { key: 'key', label: t('content.replies.key'), className: 'font-mono text-sm' },
                    { key: 'status', label: t('content.status'), render: (row) => <Badge tone={statusTone(row.status)}>{t(`content.statuses.${row.status}`)}</Badge> },
                    { key: 'updated_at', label: t('content.updated'), sort: 'updated', render: (row) => row.updated_at ?? '—' },
                ]}
            />
        </>
    );
}
