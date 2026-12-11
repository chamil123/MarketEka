import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { heldClass } from '@/lib/legalRequests';
import { fileSize, overdueClass } from '@/lib/privacy';
import { useT } from '@/lib/useT';
import type { DataRequestRow } from './Index';

type Props = {
    request: DataRequestRow & {
        staff: string | null;
        note: string | null;
        completed_at: string | null;
        ready: boolean;
        bytes: number | null;
        expires_at: string | null;
        downloaded_at: string | null;
        summary: Record<string, number> | null;
    };
    urls: { list: string; download: string };
};

const panel = 'space-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';

/**
 * One data request (K-4-18): who asked, how, when it is due and what was done. A copy can be
 * downloaded, with a reason, to hand to a member who asked outside the website; the download is
 * audited. A closed account shows what was erased, as counts only.
 */
export default function DataRequest({ request, urls }: Props) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const rows: [string, string | null][] = [
        [t('privacy.columns.type'), t(`privacy.types.${request.type}`)],
        [t('privacy.columns.status'), t(`privacy.statuses.${request.status}`)],
        [t('privacy.columns.source'), t(`privacy.sources.${request.source}`)],
        [t('privacy.fields.staff'), request.staff],
        [t('privacy.fields.note'), request.note],
        [t('privacy.columns.created_at'), request.created_at],
        [request.type === 'deletion' ? t('privacy.fields.erase_on') : t('privacy.columns.due_at'), request.due_at],
        [t('privacy.fields.completed_at'), request.completed_at],
    ];
    if (request.type === 'export' && request.status === 'done') {
        rows.push([
            t('privacy.fields.file'),
            request.ready && request.bytes !== null && request.expires_at ? t('privacy.fields.file_ready', { size: fileSize(request.bytes), until: request.expires_at }) : t('privacy.fields.file_gone'),
        ]);
        rows.push([t('privacy.fields.downloaded_at'), request.downloaded_at]);
    }

    return (
        <>
            <Head title={t('privacy.one', { id: request.id })} />
            <Link href={urls.list} className={linkClass}>
                {t('privacy.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{t('privacy.one', { id: request.id })}</h1>
            <p className="text-sm">
                {request.member_url ? (
                    <Link href={request.member_url} className={linkClass}>
                        {request.member_name ?? t('privacy.no_name')}
                    </Link>
                ) : (
                    '—'
                )}
                {request.overdue && <span className={overdueClass}>{t('privacy.overdue')}</span>}
                {request.held && <span className={`ms-2 ${heldClass}`}>{t('privacy.held')}</span>}
            </p>

            <section className={panel}>
                <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                    {rows
                        .filter(([, value]) => value !== null && value !== '')
                        .map(([label, value]) => (
                            <div key={label} className="contents">
                                <dt className="font-medium text-slate-600 dark:text-slate-400">{label}</dt>
                                <dd className="whitespace-pre-line">{value}</dd>
                            </div>
                        ))}
                </dl>
            </section>

            {request.summary && (
                <section className={panel}>
                    <h2 className="font-semibold">{t('privacy.fields.summary')}</h2>
                    <ul className="text-sm">
                        {Object.entries(request.summary).map(([part, count]) => (
                            <li key={part}>
                                <span className="font-mono">{part}</span>: {count}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {request.ready && (
                <button type="button" className={buttonClass} onClick={() => setOpen(true)}>
                    {t('privacy.download')}
                </button>
            )}

            <ConfirmDialog
                open={open}
                title={t('privacy.download_title')}
                message={t('privacy.download_message')}
                confirmLabel={t('privacy.download')}
                requireReason
                processing={processing}
                error={error}
                onConfirm={(reason) =>
                    router.post(
                        urls.download,
                        { reason },
                        {
                            onStart: () => setProcessing(true),
                            onFinish: () => setProcessing(false),
                            onSuccess: () => setOpen(false),
                            onError: (e) => setError(e.reason),
                        },
                    )
                }
                onCancel={() => setOpen(false)}
            />
        </>
    );
}
