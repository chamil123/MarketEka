import { Head } from '@inertiajs/react';
import { useT } from '@/lib/useT';

type Rule = { key: string; label: string; period: string; last_count: number | null };
type LastRun = { at: string; failed: string[]; unapplied: string[] } | null;

/**
 * How long each kind of record is kept (K-4-19), and what the last nightly run removed. Read only:
 * a period changes in config/retention.php, with the privacy notice.
 */
export default function Retention({ rules, last_run }: { rules: Rule[]; last_run: LastRun }) {
    const t = useT();

    return (
        <>
            <Head title={t('ui.platform.retention_title')} />
            <h1 className="text-2xl font-semibold">{t('ui.platform.retention_title')}</h1>
            <p className="max-w-prose text-sm text-slate-600 dark:text-slate-400">{t('ui.platform.retention_help')}</p>

            {last_run === null ? (
                <p className="text-sm">{t('ui.platform.retention_never')}</p>
            ) : (
                <div className="space-y-1 text-sm">
                    <p>{t('ui.platform.retention_last', { time: last_run.at })}</p>
                    {last_run.failed.length > 0 && <p className="font-medium text-red-800 dark:text-red-300">{t('ui.platform.retention_failed', { rules: last_run.failed.join(', ') })}</p>}
                    {last_run.unapplied.length > 0 && <p className="font-medium text-red-800 dark:text-red-300">{t('ui.platform.retention_unapplied', { rules: last_run.unapplied.join(', ') })}</p>}
                </div>
            )}

            <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table className="w-full text-start text-sm">
                    <thead className="bg-slate-50 dark:bg-slate-800">
                        <tr>
                            <th scope="col" className="p-3 text-start font-medium" />
                            <th scope="col" className="p-3 text-start font-medium">
                                {t('ui.platform.retention_kept')}
                            </th>
                            <th scope="col" className="p-3 text-end font-medium">
                                {t('ui.platform.retention_count')}
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-200 dark:divide-slate-800">
                        {rules.map((rule) => (
                            <tr key={rule.key}>
                                <th scope="row" className="p-3 text-start font-normal">
                                    {rule.label}
                                </th>
                                <td className="p-3 whitespace-nowrap">{rule.period}</td>
                                <td className="p-3 text-end tabular-nums">{rule.last_count ?? '–'}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}
