import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { heldClass, targetActions, type TargetType } from '@/lib/legalRequests';
import { fileSize, overdueClass } from '@/lib/privacy';
import { useT } from '@/lib/useT';
import type { LegalRequestRow } from './Index';

type Target = {
    id: number;
    type: TargetType;
    reference: string;
    label: string | null;
    url: string | null;
    status: string | null;
    parties: { buyer: string | null; seller: string | null } | null;
    copy_state: { ready: boolean; preparing: boolean; bytes: number | null; expires_at: string | null } | null;
    acted_at: string | null;
    acted_by: string | null;
    urls: { take_down: string; copy: string; download: string };
};

type Props = {
    request: LegalRequestRow & {
        received_via: string;
        scope: string;
        staff: string | null;
        handled_by: string | null;
        handled_at: string | null;
        response_summary: string | null;
        created_at: string;
        hold_date: string | null;
        targets: Target[];
    };
    target_types: TargetType[];
    copy_days: number;
    today: string;
    urls: { list: string; add: string; hold: string; release: string; close: string };
};

type Dialog = { action: 'take_down' | 'copy' | 'download' | 'hold' | 'release'; url: string };

const panel = 'space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';
const inputClass = 'rounded-md border border-slate-300 px-3 py-2 aria-invalid:border-red-600 dark:border-slate-700 dark:bg-slate-950';
const dangerClass = 'rounded-lg bg-red-700 px-3.5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-800 disabled:opacity-50';

/**
 * One legal request (K-4-20): what it asks, as written; what it names and what was done to each
 * (an ad taken down under L01, a copy of a member's data for the authority); its hold; its answer.
 * Each step asks for confirmation, the sensitive ones with a reason, and is audited.
 */
export default function LegalRequest({ request, target_types, copy_days, today, urls }: Props) {
    const t = useT();
    const open = request.status === 'open';
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const [holdDate, setHoldDate] = useState(request.hold_date ?? '');
    const [adding, setAdding] = useState<{ type: TargetType; reference: string }>({ type: target_types[0] ?? 'member', reference: '' });
    const [answer, setAnswer] = useState('');
    const [errors, setErrors] = useState<Record<string, string | undefined>>({});

    const post = (url: string, data: Record<string, string>, onDone?: () => void) =>
        router.post(url, data, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => {
                setDialog(null);
                setErrors({});
                onDone?.();
            },
            onError: (e) => {
                setErrors(e);
                setError(e.reason ?? e.hold_until ?? Object.values(e)[0]);
            },
        });

    const ask = (action: Dialog['action'], url: string) => {
        setError(undefined);
        setDialog({ action, url });
    };

    const dialogs: Record<Dialog['action'], { title: string; message: string; confirm: string; reason: boolean; danger: boolean }> = {
        take_down: { title: t('legal_requests.targets.take_down_title'), message: t('legal_requests.targets.take_down_message'), confirm: t('legal_requests.targets.take_down'), reason: true, danger: true },
        copy: { title: t('legal_requests.targets.copy_title'), message: t('legal_requests.targets.copy_message', { days: copy_days }), confirm: t('legal_requests.targets.copy'), reason: false, danger: false },
        download: { title: t('legal_requests.targets.download_title'), message: t('legal_requests.targets.download_message'), confirm: t('legal_requests.targets.download'), reason: true, danger: false },
        hold: { title: t('legal_requests.hold.set_title'), message: t('legal_requests.hold.set_message'), confirm: t('legal_requests.hold.set'), reason: true, danger: false },
        release: { title: t('legal_requests.hold.release_title'), message: t('legal_requests.hold.release_message'), confirm: t('legal_requests.hold.release'), reason: true, danger: true },
    };
    const shown = dialog === null ? null : dialogs[dialog.action];

    const statusLabel = (target: Target) => {
        if (target.status === null) return null;
        if (target.type === 'ad') return t(`moderation.statuses.${target.status}`);
        if (target.type === 'member') return t(`members.statuses.${target.status}`);
        return null;
    };

    const rows: [string, string | null][] = [
        [t('legal_requests.columns.kind'), t(`legal_requests.kinds.${request.kind}`)],
        [t('legal_requests.columns.status'), t(`legal_requests.statuses.${request.status}`)],
        [t('legal_requests.columns.authority'), request.authority],
        [t('legal_requests.columns.reference'), request.reference],
        [t('legal_requests.fields.received_via'), t(`legal_requests.channels.${request.received_via}`)],
        [t('legal_requests.columns.received_at'), request.received_at],
        [t('legal_requests.columns.due_at'), request.due_at],
        [t('legal_requests.fields.staff'), request.staff],
        [t('legal_requests.fields.created_at'), request.created_at],
        [t('legal_requests.fields.handled_by'), request.handled_by],
        [t('legal_requests.fields.handled_at'), request.handled_at],
    ];

    return (
        <>
            <Head title={t('legal_requests.one', { reference: request.reference })} />
            <Link href={urls.list} className={linkClass}>
                {t('legal_requests.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{t('legal_requests.one', { reference: request.reference })}</h1>
            <p className="text-sm">
                {request.authority}
                {request.overdue && <span className={overdueClass}>{t('legal_requests.overdue')}</span>}
                {request.held && <span className={`ms-2 ${heldClass}`}>{t('legal_requests.held')}</span>}
            </p>

            <section className={panel}>
                <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                    {rows
                        .filter(([, value]) => value !== null && value !== '')
                        .map(([label, value]) => (
                            <div key={label} className="contents">
                                <dt className="font-medium text-slate-600 dark:text-slate-400">{label}</dt>
                                <dd>{value}</dd>
                            </div>
                        ))}
                </dl>
                <h2 className="font-semibold">{t('legal_requests.fields.scope')}</h2>
                <p className="text-sm whitespace-pre-line">{request.scope}</p>
                {request.response_summary && (
                    <>
                        <h2 className="font-semibold">{t('legal_requests.fields.response_summary')}</h2>
                        <p className="text-sm whitespace-pre-line">{request.response_summary}</p>
                    </>
                )}
            </section>

            <section className={panel} aria-labelledby="hold-title">
                <h2 id="hold-title" className="font-semibold">
                    {t('legal_requests.hold.title')}
                </h2>
                <p className="text-sm">{request.held && request.hold_until ? t('legal_requests.hold.active', { until: request.hold_until }) : t('legal_requests.hold.none')}</p>
                <div className="flex flex-wrap items-end gap-3">
                    <label className="space-y-1 text-sm">
                        <span className="block font-medium">{t('legal_requests.hold.until')}</span>
                        <input
                            type="date"
                            value={holdDate}
                            min={today}
                            onChange={(event) => setHoldDate(event.target.value)}
                            className={inputClass}
                            aria-invalid={errors.hold_until ? true : undefined}
                            aria-describedby={errors.hold_until ? 'hold-error' : undefined}
                        />
                    </label>
                    <button type="button" className={buttonClass} disabled={holdDate === ''} onClick={() => ask('hold', urls.hold)}>
                        {t('legal_requests.hold.set')}
                    </button>
                    {request.held && (
                        <button type="button" className={dangerClass} onClick={() => ask('release', urls.release)}>
                            {t('legal_requests.hold.release')}
                        </button>
                    )}
                </div>
                {errors.hold_until && (
                    <p id="hold-error" role="alert" className="text-sm text-red-700 dark:text-red-400">
                        {errors.hold_until}
                    </p>
                )}
            </section>

            <section className={panel} aria-labelledby="targets-title">
                <h2 id="targets-title" className="font-semibold">
                    {t('legal_requests.targets.title')}
                </h2>
                {request.targets.length === 0 && <p className="text-sm">{t('legal_requests.targets.none')}</p>}
                <ul className="divide-y divide-slate-200 dark:divide-slate-800">
                    {request.targets.map((target) => {
                        const actions = targetActions(target, open);
                        const name = target.label ?? (target.type === 'ad' && target.status !== null ? t('legal_requests.targets.no_title') : null);
                        const status = statusLabel(target);
                        return (
                            <li key={target.id} className="space-y-1 py-3 text-sm">
                                <p>
                                    <span className="font-medium">{t(`legal_requests.target_types.${target.type}`)}</span> <span className="font-mono">{target.reference}</span>
                                    {status && <span className="ms-2 text-slate-600 dark:text-slate-400">{status}</span>}
                                </p>
                                {target.type === 'conversation' ? (
                                    <p>
                                        {target.parties
                                            ? t('legal_requests.targets.parties', { buyer: target.parties.buyer ?? '—', seller: target.parties.seller ?? '—' })
                                            : t('legal_requests.targets.gone')}
                                    </p>
                                ) : target.url ? (
                                    <p>
                                        <Link href={target.url} className={linkClass}>
                                            {name ?? target.reference}
                                        </Link>
                                    </p>
                                ) : (
                                    <p>{t('legal_requests.targets.gone')}</p>
                                )}
                                {target.acted_at && <p>{t('legal_requests.targets.acted', { at: target.acted_at, by: target.acted_by ?? '—' })}</p>}
                                {target.copy_state && (
                                    <p>
                                        {target.copy_state.preparing
                                            ? t('legal_requests.targets.copy_preparing')
                                            : target.copy_state.ready && target.copy_state.bytes !== null && target.copy_state.expires_at
                                              ? t('legal_requests.targets.copy_ready', { size: fileSize(target.copy_state.bytes), until: target.copy_state.expires_at })
                                              : t('legal_requests.targets.copy_gone')}
                                    </p>
                                )}
                                <div className="flex flex-wrap gap-2">
                                    {actions.takeDown && (
                                        <button type="button" className={dangerClass} onClick={() => ask('take_down', target.urls.take_down)}>
                                            {t('legal_requests.targets.take_down')}
                                        </button>
                                    )}
                                    {actions.copy && (
                                        <button type="button" className={buttonClass} onClick={() => ask('copy', target.urls.copy)}>
                                            {t('legal_requests.targets.copy')}
                                        </button>
                                    )}
                                    {actions.download && (
                                        <button type="button" className={buttonClass} onClick={() => ask('download', target.urls.download)}>
                                            {t('legal_requests.targets.download')}
                                        </button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>

                {open && (
                    <form
                        className="flex flex-wrap items-end gap-3 border-t border-slate-200 pt-3 dark:border-slate-800"
                        onSubmit={(event) => {
                            event.preventDefault();
                            post(urls.add, adding, () => setAdding({ ...adding, reference: '' }));
                        }}
                    >
                        <h3 className="w-full text-sm font-semibold">{t('legal_requests.targets.add')}</h3>
                        <label className="space-y-1 text-sm">
                            <span className="block font-medium">{t('legal_requests.targets.type')}</span>
                            <select value={adding.type} onChange={(event) => setAdding({ ...adding, type: event.target.value as TargetType })} className={inputClass}>
                                {target_types.map((type) => (
                                    <option key={type} value={type}>
                                        {t(`legal_requests.target_types.${type}`)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="space-y-1 text-sm">
                            <span className="block font-medium">{t('legal_requests.targets.reference')}</span>
                            <input
                                value={adding.reference}
                                maxLength={26}
                                onChange={(event) => setAdding({ ...adding, reference: event.target.value })}
                                className={`${inputClass} font-mono`}
                                aria-invalid={errors.reference ? true : undefined}
                                aria-describedby={errors.reference ? 'reference-error' : undefined}
                            />
                        </label>
                        <button type="submit" className={buttonClass} disabled={processing || adding.reference.trim() === ''}>
                            {t('legal_requests.targets.add_submit')}
                        </button>
                        {errors.reference && (
                            <p id="reference-error" role="alert" className="w-full text-sm text-red-700 dark:text-red-400">
                                {errors.reference}
                            </p>
                        )}
                    </form>
                )}
            </section>

            {open && (
                <section className={panel} aria-labelledby="answer-title">
                    <h2 id="answer-title" className="font-semibold">
                        {t('legal_requests.answer.title')}
                    </h2>
                    <p className="text-sm text-slate-600 dark:text-slate-400">{t('legal_requests.answer.help')}</p>
                    <label className="block space-y-1 text-sm">
                        <span className="block font-medium">{t('legal_requests.answer.summary')}</span>
                        <textarea
                            value={answer}
                            rows={4}
                            maxLength={5000}
                            onChange={(event) => setAnswer(event.target.value)}
                            className={`w-full ${inputClass}`}
                            aria-invalid={errors.response_summary ? true : undefined}
                            aria-describedby={errors.response_summary ? 'answer-error' : undefined}
                        />
                    </label>
                    {errors.response_summary && (
                        <p id="answer-error" role="alert" className="text-sm text-red-700 dark:text-red-400">
                            {errors.response_summary}
                        </p>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <button type="button" className={buttonClass} disabled={processing} onClick={() => post(urls.close, { outcome: 'answered', response_summary: answer })}>
                            {t('legal_requests.answer.answered')}
                        </button>
                        <button type="button" className={dangerClass} disabled={processing} onClick={() => post(urls.close, { outcome: 'refused', response_summary: answer })}>
                            {t('legal_requests.answer.refused')}
                        </button>
                    </div>
                </section>
            )}

            <ConfirmDialog
                open={dialog !== null}
                title={shown?.title ?? ''}
                message={shown?.message ?? ''}
                confirmLabel={shown?.confirm ?? ''}
                tone={shown?.danger ? 'danger' : 'default'}
                requireReason={shown?.reason ?? false}
                processing={processing}
                error={error}
                onConfirm={(reason) => {
                    if (dialog === null) return;
                    post(dialog.url, dialog.action === 'hold' ? { hold_until: holdDate, reason } : { reason });
                }}
                onCancel={() => setDialog(null)}
            />
        </>
    );
}
