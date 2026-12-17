import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useId, useRef, useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import FormDialog, { Field, fieldClass } from '@/kit/FormDialog';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

type Status = 'pending' | 'approved' | 'rejected' | 'revoked' | 'withdrawn';

type Reason = { code: string; label: string; help: string };

type Props = {
    /** A business's papers, or a member's identity paper (K-5-10): the same page with its own words. */
    kind: 'business' | 'identity';
    verification: {
        id: string;
        name: string;
        document: string;
        number_end: string | null;
        status: Status;
        reason: string | null;
        note: string | null;
        submitted_at: string;
        reviewed_by: string | null;
        reviewed_at: string | null;
        documents_deleted: boolean;
        documents: { state: 'processing' | 'ready' | 'failed'; url: string | null }[];
        superseded: boolean;
    };
    business: { name: string; type: string; registration_no: string; city: string | null; status: string } | null;
    member: { id: string; name: string | null; member_since: string | null; phone_verified: boolean; url: string | null } | null;
    reasons: Reason[];
    plan: Plan | null;
    team: Team | null;
    urls: { list: string; approve: string; reject: string; revoke: string };
};

/** The business's team (K-5-02), read only: staff never change it. */
type Team = {
    members: { name: string | null; role: string; role_label: string; joined_at: string | null; url: string | null }[];
    invitations: string;
};

type Plan = {
    name: string;
    until: string | null;
    booked_until: string | null;
    offer: string | null;
    orders: { id: string; product: string; status: string; offer: string | null; from: string | null; to: string | null; total: string; reason: string | null }[];
    products: { code: string; name: string }[];
    grant_url: string | null;
};

type Open = 'approve' | 'reject' | 'revoke' | null;

const panel = 'space-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';
const field = 'w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none dark:border-slate-700 dark:bg-slate-950';

/**
 * One business's papers (K-5-01): what the member says beside the photos, and the decision.
 * Staff verify, refuse with a reason the member reads, or withdraw a badge with a written reason;
 * they never change what the member sent.
 */
export default function BusinessShow({ kind, verification, business, member, reasons, plan, team, urls }: Props) {
    const t = useT();
    const ns = kind === 'identity' ? 'identity_checks' : 'businesses';
    const [open, setOpen] = useState<Open>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<{ reason_code?: string; note?: string; reason?: string }>({});

    const post = (url: string, data: Record<string, string>) =>
        router.post(url, data, {
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setOpen(null),
            onError: (e) => setErrors({ reason_code: e.reason_code, note: e.note, reason: e.reason }),
        });
    const status = t(`${ns}.statuses.${verification.status}`);
    const row = (label: string, value: string | null) => (
        <div className="grid grid-cols-[12rem_1fr] gap-2 text-sm">
            <dt className="text-slate-600 dark:text-slate-400">{label}</dt>
            <dd>{value ?? t(`${ns}.fields.none`)}</dd>
        </div>
    );

    return (
        <>
            <Head title={t(`${ns}.one`, { name: verification.name })} />
            <Link href={urls.list} className={linkClass}>
                {t(`${ns}.back`)}
            </Link>
            <h1 className="text-2xl font-semibold">{t(`${ns}.one`, { name: verification.name })}</h1>
            <p className="text-sm">{status}</p>
            {verification.superseded && <p className="text-sm text-amber-800 dark:text-amber-300">{t(`${ns}.superseded`)}</p>}

            <div className="grid gap-4 lg:grid-cols-2">
                <section className={panel}>
                    <h2 className="font-semibold">{t(`${ns}.sections.business`)}</h2>
                    <dl className="space-y-1">
                        {row(t(`${ns}.fields.name`), business?.name ?? verification.name)}
                        {kind === 'business' && row(t(`${ns}.fields.type`), business?.type ?? null)}
                        {kind === 'business' && row(t(`${ns}.fields.registration_no`), business?.registration_no ?? null)}
                        {row(t(`${ns}.fields.number_end`), verification.number_end)}
                        {kind === 'business' && row(t(`${ns}.fields.city`), business?.city ?? null)}
                        {row(t(`${ns}.fields.document`), verification.document)}
                        {row(t(`${ns}.fields.submitted_at`), verification.submitted_at)}
                    </dl>
                </section>

                <section className={panel}>
                    <h2 className="font-semibold">{t(`${ns}.sections.member`)}</h2>
                    {member && (
                        <dl className="space-y-1">
                            {row(t(`${ns}.fields.member_name`), member.name ?? t(`${ns}.fields.unnamed`))}
                            {row(t(`${ns}.fields.member_since`), member.member_since)}
                            {row(t(`${ns}.fields.phone_verified`), member.phone_verified ? t(`${ns}.fields.yes`) : t(`${ns}.fields.no`))}
                        </dl>
                    )}
                    {member?.url && (
                        <Link href={member.url} className={linkClass}>
                            {t(`${ns}.fields.open_member`)}
                        </Link>
                    )}
                </section>
            </div>

            <section className={panel}>
                <h2 className="font-semibold">{t(`${ns}.sections.papers`)}</h2>
                {verification.documents_deleted ? (
                    <p className="text-sm">{t(`${ns}.documents.deleted`)}</p>
                ) : (
                    <>
                        <p className="text-sm text-slate-600 dark:text-slate-400">{t(`${ns}.documents.privacy`)}</p>
                        <ul className="grid gap-4 md:grid-cols-2">
                            {verification.documents.map((document, index) => (
                                <li key={index} className="space-y-1">
                                    {document.url ? (
                                        <img
                                            src={document.url}
                                            alt={t(`${ns}.documents.photo`, { n: index + 1 })}
                                            className="max-h-[70vh] w-full rounded-lg border border-slate-200 object-contain dark:border-slate-700"
                                            referrerPolicy="no-referrer"
                                        />
                                    ) : (
                                        <p className="text-sm">{t(`${ns}.documents.${document.state === 'failed' ? 'failed' : 'processing'}`, { n: index + 1 })}</p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </section>

            <section className={panel}>
                <h2 className="font-semibold">{t(`${ns}.sections.decision`)}</h2>
                {verification.reviewed_at && (
                    <p className="text-sm">
                        {verification.reviewed_by
                            ? t(`${ns}.decided`, { status, name: verification.reviewed_by, at: verification.reviewed_at })
                            : t(`${ns}.decided_by_system`, { status, at: verification.reviewed_at })}
                    </p>
                )}
                {verification.reason && <p className="text-sm font-medium">{verification.reason}</p>}
                {verification.note && <p className="whitespace-pre-line text-sm">{verification.note}</p>}
                {verification.status === 'pending' ? (
                    <div className="flex flex-wrap gap-2">
                        <button type="button" onClick={() => setOpen('approve')} className="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-700">
                            {t(`${ns}.actions.approve`)}
                        </button>
                        <button type="button" onClick={() => setOpen('reject')} className={buttonClass}>
                            {t(`${ns}.actions.reject`)}
                        </button>
                    </div>
                ) : verification.status === 'approved' ? (
                    <button type="button" onClick={() => setOpen('revoke')} className="rounded-lg bg-red-700 px-3.5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-800">
                        {t(`${ns}.actions.revoke`)}
                    </button>
                ) : (
                    <p className="text-sm">{t(`${ns}.view_only`)}</p>
                )}
            </section>

            {plan && <PlanPanel plan={plan} />}
            {team && <TeamPanel team={team} />}

            <ConfirmDialog
                open={open === 'approve'}
                title={t(`${ns}.actions.approve_title`)}
                message={t(`${ns}.actions.approve_message`)}
                confirmLabel={t(`${ns}.actions.approve`)}
                processing={processing}
                onConfirm={() => post(urls.approve, {})}
                onCancel={() => setOpen(null)}
            />
            <ConfirmDialog
                open={open === 'revoke'}
                title={t(`${ns}.actions.revoke_title`)}
                message={t(`${ns}.actions.revoke_message`)}
                confirmLabel={t(`${ns}.actions.revoke`)}
                tone="danger"
                requireReason
                processing={processing}
                error={errors.reason}
                onConfirm={(reason) => post(urls.revoke, { reason })}
                onCancel={() => setOpen(null)}
            />
            <RejectDialog
                open={open === 'reject'}
                ns={ns}
                reasons={reasons}
                processing={processing}
                errors={errors}
                onConfirm={(code, note) => post(urls.reject, { reason_code: code, note })}
                onCancel={() => setOpen(null)}
            />
        </>
    );
}

/** Who works for the business (K-5-02): names, roles and since when; never their numbers. */
function TeamPanel({ team }: { team: Team }) {
    const t = useT();

    return (
        <section className={panel}>
            <h2 className="font-semibold">{t('businesses.team.title')}</h2>
            <p className="text-sm text-slate-600 dark:text-slate-400">{t('businesses.team.intro')}</p>
            <ul className="divide-y divide-slate-200 dark:divide-slate-800">
                {team.members.map((member, index) => (
                    <li key={index} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm">
                        <span className="font-medium">{member.name ?? t('businesses.fields.unnamed')}</span>
                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs dark:bg-slate-800">{member.role_label}</span>
                        {member.joined_at && <span className="text-slate-600 dark:text-slate-400">{t('businesses.team.joined', { date: member.joined_at })}</span>}
                        {member.url && (
                            <Link href={member.url} className={`${linkClass} ms-auto`}>
                                {t('businesses.team.open')}
                            </Link>
                        )}
                    </li>
                ))}
            </ul>
            <p className="text-sm">{team.invitations}</p>
        </section>
    );
}

/** Refusing: one reason the member reads in their language, with what to do, and an optional note. */
function RejectDialog({
    open,
    ns,
    reasons,
    processing,
    errors,
    onConfirm,
    onCancel,
}: {
    open: boolean;
    ns: 'businesses' | 'identity_checks';
    reasons: Reason[];
    processing: boolean;
    errors: { reason_code?: string; note?: string };
    onConfirm: (code: string, note: string) => void;
    onCancel: () => void;
}) {
    const t = useT();
    const ref = useRef<HTMLDialogElement>(null);
    const [code, setCode] = useState('');
    const [note, setNote] = useState('');
    const titleId = useId();
    const reasonId = useId();
    const noteId = useId();

    useEffect(() => {
        const dialog = ref.current;
        if (dialog === null) return;
        if (open && !dialog.open) {
            setCode('');
            setNote('');
            dialog.showModal();
        } else if (!open && dialog.open) {
            dialog.close();
        }
    }, [open]);
    const chosen = reasons.find((reason) => reason.code === code);

    return (
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            onCancel={(e) => {
                e.preventDefault();
                onCancel();
            }}
            className="m-auto w-full max-w-xl rounded-2xl bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-900/50 dark:bg-slate-900 dark:text-slate-100"
        >
            <form
                method="dialog"
                className="space-y-4 p-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (chosen && !processing) onConfirm(code, note.trim());
                }}
            >
                <h2 id={titleId} className="text-lg font-semibold">
                    {t(`${ns}.actions.reject_title`)}
                </h2>
                <div className="space-y-1">
                    <label htmlFor={reasonId} className="block text-sm font-medium">
                        {t(`${ns}.actions.reason`)}
                    </label>
                    <select
                        id={reasonId}
                        value={code}
                        onChange={(e) => setCode(e.target.value)}
                        required
                        aria-invalid={errors.reason_code ? true : undefined}
                        className={field}
                    >
                        <option value="">—</option>
                        {reasons.map((reason) => (
                            <option key={reason.code} value={reason.code}>
                                {reason.label}
                            </option>
                        ))}
                    </select>
                    {chosen && <p className="text-sm text-slate-600 dark:text-slate-400">{chosen.help}</p>}
                    {errors.reason_code && (
                        <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                            {errors.reason_code}
                        </p>
                    )}
                </div>
                <div className="space-y-1">
                    <label htmlFor={noteId} className="block text-sm font-medium">
                        {t(`${ns}.actions.note`)}
                    </label>
                    <textarea id={noteId} value={note} onChange={(e) => setNote(e.target.value)} rows={3} maxLength={1000} aria-describedby={`${noteId}-help`} className={field} />
                    <p id={`${noteId}-help`} className="text-sm text-slate-600 dark:text-slate-400">
                        {t(`${ns}.actions.note_hint`)}
                    </p>
                    {errors.note && (
                        <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                            {errors.note}
                        </p>
                    )}
                </div>
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onCancel} className={buttonClass}>
                        {t('ui.common.cancel')}
                    </button>
                    <button type="submit" disabled={!chosen || processing} className="rounded-md bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 disabled:opacity-50">
                        {processing ? t('ui.common.working') : t(`${ns}.actions.reject`)}
                    </button>
                </div>
            </form>
        </dialog>
    );
}

/**
 * A verified business's plan (K-6-09): which, until when and how it came, its plan orders, and
 * "Give a plan" for staff with billing.grant (free, with a reason, audited).
 */
function PlanPanel({ plan }: { plan: Plan }) {
    const t = useT();
    const ids = { product: useId(), reason: useId() };
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState({ product: plan.products[0]?.code ?? '', reason: '' });
    const [errors, setErrors] = useState<{ product?: string; reason?: string; business?: string }>({});
    const [processing, setProcessing] = useState(false);

    const submit = () => {
        if (plan.grant_url === null) return;
        router.post(plan.grant_url, form, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setOpen(false),
            onError: (e) => setErrors(e),
        });
    };

    return (
        <section className={panel} aria-labelledby="plan-title">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <h2 id="plan-title" className="font-semibold">
                    {t('businesses.plan.title')}
                </h2>
                {plan.grant_url !== null && plan.products.length > 0 && (
                    <button
                        type="button"
                        onClick={() => {
                            setErrors({});
                            setOpen(true);
                        }}
                        className={buttonClass}
                    >
                        {t('businesses.plan.give')}
                    </button>
                )}
            </div>
            <p className="text-sm">{plan.until ? t('businesses.plan.until', { name: plan.name, date: plan.until }) : t('businesses.plan.free')}</p>
            {plan.offer && <p className="text-sm">{t('businesses.plan.offer', { offer: t(`billing.offers.${plan.offer}`) })}</p>}
            {plan.booked_until && <p className="text-sm">{t('businesses.plan.booked_until', { date: plan.booked_until })}</p>}

            <h3 className="pt-2 text-sm font-semibold">{t('businesses.plan.orders')}</h3>
            {plan.orders.length === 0 ? (
                <p className="text-sm text-slate-600 dark:text-slate-400">{t('businesses.plan.none')}</p>
            ) : (
                <ul className="divide-y divide-slate-200 text-sm dark:divide-slate-800">
                    {plan.orders.map((order) => (
                        <li key={order.id} className="space-y-0.5 py-2">
                            <p className="font-medium">
                                {order.product} · {t(`billing.statuses.${order.status}`)} · {order.offer ? t(`billing.offers.${order.offer}`) : order.total}
                            </p>
                            {order.from && order.to && <p className="text-slate-600 dark:text-slate-400">{t('businesses.plan.runs', { from: order.from, to: order.to })}</p>}
                            {order.reason && <p className="whitespace-pre-line text-slate-600 dark:text-slate-400">{order.reason}</p>}
                        </li>
                    ))}
                </ul>
            )}

            <FormDialog
                open={open}
                title={t('businesses.plan.give_title')}
                intro={t('businesses.plan.give_help')}
                submitLabel={t('businesses.plan.submit')}
                processing={processing}
                onSubmit={submit}
                onCancel={() => setOpen(false)}
            >
                {errors.business && (
                    <p role="alert" className="text-sm text-red-700 dark:text-red-400">
                        {errors.business}
                    </p>
                )}
                <Field id={ids.product} label={t('businesses.plan.product')} error={errors.product}>
                    <select id={ids.product} value={form.product} onChange={(e) => setForm({ ...form, product: e.target.value })} className={fieldClass}>
                        {plan.products.map((product) => (
                            <option key={product.code} value={product.code}>
                                {product.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id={ids.reason} label={t('businesses.plan.reason')} hint={t('businesses.plan.reason_hint')} error={errors.reason}>
                    <textarea
                        id={ids.reason}
                        rows={3}
                        required
                        maxLength={2000}
                        value={form.reason}
                        onChange={(e) => setForm({ ...form, reason: e.target.value })}
                        aria-describedby={`${ids.reason}-hint`}
                        aria-invalid={errors.reason ? true : undefined}
                        className={fieldClass}
                    />
                </Field>
            </FormDialog>
        </section>
    );
}
