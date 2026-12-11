import { Head, Link } from '@inertiajs/react';
import { useT } from '@/lib/useT';
import { actionLabel, actorLabel, subjectLabel, type EntrySummary } from '@/lib/audit';

type Entry = EntrySummary & {
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    reason: string | null;
    user_agent: string | null;
    request_id: string | null;
    at_utc: string;
};

function Values({ title, values }: { title: string; values: Record<string, unknown> | null }) {
    const t = useT();

    return (
        <section className="min-w-0 flex-1 space-y-2">
            <h2 className="font-semibold">{title}</h2>
            {values === null || Object.keys(values).length === 0 ? (
                <p className="text-sm text-slate-500">{t('audit.nothing_recorded')}</p>
            ) : (
                <pre className="overflow-x-auto rounded-lg bg-slate-100 p-3 font-mono text-xs dark:bg-slate-800">{JSON.stringify(values, null, 2)}</pre>
            )}
        </section>
    );
}

export default function AuditShow({ entry, back }: { entry: Entry; back: string }) {
    const t = useT();
    const rows: [string, string][] = [
        [t('audit.columns.at'), `${entry.at} (${entry.at_utc})`],
        [t('audit.columns.actor'), actorLabel(t, entry.actor)],
        [t('audit.columns.action'), actionLabel(t, entry.action)],
        [t('audit.columns.subject'), subjectLabel(t, entry.subject)],
        [t('audit.fields.reason'), entry.reason ?? ''],
        [t('audit.columns.ip'), entry.ip ?? ''],
        [t('audit.fields.user_agent'), entry.user_agent ?? ''],
        [t('audit.fields.request_id'), entry.request_id ?? ''],
    ];

    return (
        <>
            <Head title={t('audit.entry', { id: entry.id })} />
            <Link href={back} className="text-sm underline">
                {t('ui.common.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{t('audit.entry', { id: entry.id })}</h1>
            <dl className="grid grid-cols-1 gap-x-6 gap-y-2 rounded-lg border border-slate-200 bg-white p-4 text-sm sm:grid-cols-[12rem_1fr] dark:border-slate-800 dark:bg-slate-900">
                {rows.map(([label, value]) => (
                    <div key={label} className="contents">
                        <dt className="font-medium text-slate-600 dark:text-slate-400">{label}</dt>
                        <dd className="break-words">{value}</dd>
                    </div>
                ))}
            </dl>
            <div className="flex flex-col gap-4 md:flex-row">
                <Values title={t('audit.fields.before')} values={entry.before} />
                <Values title={t('audit.fields.after')} values={entry.after} />
            </div>
            <p className="text-sm text-slate-600 dark:text-slate-400">{t('audit.append_only')}</p>
        </>
    );
}
