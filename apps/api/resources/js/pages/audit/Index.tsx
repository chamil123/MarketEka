import { Head, Link } from '@inertiajs/react';
import DataTable from '@/kit/DataTable';
import type { TablePage, TableQuery } from '@/lib/table';
import { useT } from '@/lib/useT';
import { actionLabel, actorLabel, subjectLabel, type EntrySummary } from '@/lib/audit';

type Props = {
    entries: TablePage<EntrySummary>;
    query: TableQuery;
    actorTypes: string[];
    /** Every action with a label, e.g. "staff.signed_in". */
    actions: string[];
};

export default function AuditIndex({ entries, query, actorTypes, actions }: Props) {
    const t = useT();
    const groups = [...new Set(actions.map((a) => a.split('.')[0] ?? a))];

    return (
        <>
            <Head title={t('audit.title')} />
            <h1 className="text-2xl font-semibold">{t('audit.title')}</h1>
            <p className="text-sm text-slate-600 dark:text-slate-400">{t('audit.append_only')}</p>

            <DataTable
                prop="entries"
                rowHref={(row) => row.url}
                caption={t('audit.title')}
                page={entries}
                query={query}
                defaults={{ sort: null, direction: 'desc' }}
                rowKey={(row) => row.id}
                filters={[
                    { key: 'actor_type', label: t('audit.filters.actor_type'), type: 'select', options: actorTypes.map((a) => ({ value: a, label: t(`audit.actor_types.${a}`) })) },
                    {
                        key: 'action',
                        label: t('audit.filters.action'),
                        type: 'select',
                        allLabel: t('audit.filters.any_action'),
                        options: [
                            ...groups.map((g) => ({ value: `${g}.`, label: t('audit.filters.all_of', { group: t(`audit.groups.${g}`) }) })),
                            ...actions.map((a) => ({ value: a, label: actionLabel(t, a) })),
                        ],
                    },
                    { key: 'from', label: t('audit.filters.from'), type: 'date' },
                    { key: 'to', label: t('audit.filters.to'), type: 'date' },
                ]}
                columns={[
                    {
                        key: 'at',
                        label: t('audit.columns.at'),
                        className: 'whitespace-nowrap',
                        render: (row) => (
                            <Link href={row.url} className="underline">
                                {row.at}
                            </Link>
                        ),
                    },
                    { key: 'actor', label: t('audit.columns.actor'), render: (row) => actorLabel(t, row.actor) },
                    { key: 'action', label: t('audit.columns.action'), render: (row) => actionLabel(t, row.action) },
                    { key: 'subject', label: t('audit.columns.subject'), render: (row) => subjectLabel(t, row.subject) },
                    { key: 'ip', label: t('audit.columns.ip'), className: 'font-mono text-xs', render: (row) => row.ip ?? '' },
                ]}
            />
        </>
    );
}
