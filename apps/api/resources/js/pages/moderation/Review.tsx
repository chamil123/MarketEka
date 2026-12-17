import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import DecisionDialog, { type Rule } from '@/components/DecisionDialog';
import SellerRiskPanel from '@/components/SellerRiskPanel';
import ConfirmDialog from '@/kit/ConfirmDialog';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { queueLabelKey, shortcutFor, type ReviewQueue, type SellerRisk } from '@/lib/moderation';
import type { Reply } from '@/lib/replies';
import { useT } from '@/lib/useT';

type Ad = {
    id: string;
    status: string;
    title: string;
    description: string;
    ad_type: string;
    category: string[];
    price: string | null;
    price_period: string | null;
    negotiable: boolean;
    place: string | null;
    facts: { field: string; label: string }[];
    photos: { full: string | null; thumb: string | null }[];
    contact: { phones: string[]; whatsapp: boolean };
    seller: {
        id: number;
        public_id: string;
        name: string | null;
        kind: 'private' | 'trader';
        status: string;
        /** The language they read Marketeka in (K-L-04). */
        locale: string;
        since: string | null;
        ads: Record<string, number>;
        decisions: { at: string | null; status: string; rule_code: string | null; title: string }[];
        strikes: number;
        /** K-7-10: points from plain rules, with the lines that made them. */
        risk: SellerRisk;
        member_url: string | null;
    };
    history: { status: string; at: string | null; actor: string; rule_code: string | null; note: string | null }[];
    submitted_at: string | null;
    waited: string | null;
    review_mode: string;
    review_queue: ReviewQueue | null;
    risk_score: number | null;
};

/** A risk rule that fired (K-2-17), as a sentence, with the published rule it points to. */
type Signal = { rule: string; text: string; code: string | null; code_title: string | null; links: { label: string; url: string }[] };

type Props = {
    ad: Ad;
    risk: { checked: boolean; signals: Signal[] };
    rules: { return: Rule[]; remove: Rule[] };
    /** Ready notes to the seller in the three languages (K-L-04). */
    replies: Reply[];
    can_decide: boolean;
    waiting: number;
    urls: { approve: string; return: string; remove: string; queue: string; next: string | null };
};

type Open = 'approve' | 'return' | 'remove' | null;

const panel = 'space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';

/**
 * One ad under review (K-2-20): as buyers will see it, what the risk rules found (K-2-17), its
 * history and its seller's, and the three decisions. Nothing on this page changes what the ad
 * says (BR6).
 */
export default function ModerationReview({ ad, risk, rules, replies, can_decide, waiting, urls }: Props) {
    const t = useT();
    const [open, setOpen] = useState<Open>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<{ rule_code?: string; reason?: string; internal_note?: string }>({});
    // For staff only (K-2-19): sent with whichever decision is made.
    const [internalNote, setInternalNote] = useState('');
    const noteId = useId();

    const post = (url: string, data: Record<string, string>) =>
        router.post(url, { ...data, internal_note: internalNote }, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => {
                setOpen(null);
                setErrors({});
            },
            onError: (e) => setErrors(e),
        });

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            const action = shortcutFor({ key: event.key, ctrlKey: event.ctrlKey, altKey: event.altKey, metaKey: event.metaKey, target: event.target as HTMLElement | null }, open !== null);
            if (action === null) return;
            if (action === 'next') {
                if (urls.next) router.visit(urls.next);
                return;
            }
            if (!can_decide) return;
            event.preventDefault();
            setErrors({});
            setOpen(action);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [open, can_decide, urls.next]);

    const ads = Object.entries(ad.seller.ads);

    return (
        <>
            <Head title={`${t('moderation.title')}: ${ad.title}`} />
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <Link href={urls.queue} className={linkClass}>
                    {t('moderation.decide.queue')}
                </Link>
                <span>{t('moderation.waiting', { count: waiting })}</span>
                {urls.next && (
                    <Link href={urls.next} className={linkClass}>
                        {t('moderation.decide.next')}
                    </Link>
                )}
            </div>

            <h1 className="text-2xl font-semibold">{ad.title}</h1>
            <p className="text-sm text-slate-600 dark:text-slate-400">
                {ad.category.join(' › ')} · {t(`moderation.ad_types.${ad.ad_type}`)} · {t(`moderation.review_modes.${ad.review_mode}`)}
                {ad.status === 'pending_review' && ` · ${t(queueLabelKey(ad.review_queue))}`}
                {ad.status === 'pending_review' && ad.risk_score !== null && ad.risk_score > 0 && ` (${t('moderation.score', { score: ad.risk_score })})`}
                {ad.submitted_at && ` · ${t('moderation.ad.sent', { at: ad.submitted_at, waited: ad.waited ?? '' })}`}
            </p>

            <div className="grid gap-4 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <article className={panel} aria-label={t('moderation.ad.as_buyers')}>
                    <h2 className="font-semibold">{t('moderation.ad.as_buyers')}</h2>
                    {ad.photos.length > 0 ? (
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            {ad.photos.map((photo, index) => (
                                <a key={index} href={photo.full ?? '#'} target="_blank" rel="noreferrer">
                                    <img src={photo.thumb ?? ''} alt={t('moderation.ad.photo', { n: index + 1 })} loading="lazy" className="aspect-[4/3] w-full rounded-lg bg-slate-100 object-cover dark:bg-slate-800" />
                                </a>
                            ))}
                        </div>
                    ) : (
                        <p className="text-sm text-slate-500">{t('moderation.ad.no_photos')}</p>
                    )}
                    <p className="text-lg font-semibold">
                        {ad.price ?? '—'}
                        {ad.negotiable && <span className="ms-2 text-sm font-normal">({t('moderation.ad.negotiable')})</span>}
                    </p>
                    {ad.place && <p className="text-sm">{ad.place}</p>}
                    {ad.facts.length > 0 && (
                        <section className="space-y-1">
                            <h3 className="font-medium">{t('moderation.ad.facts')}</h3>
                            <dl className="grid grid-cols-1 gap-x-4 gap-y-1 text-sm sm:grid-cols-[12rem_1fr]">
                                {ad.facts.map((fact) => (
                                    <div key={fact.field} className="contents">
                                        <dt className="text-slate-600 dark:text-slate-400">{fact.field}</dt>
                                        <dd>{fact.label}</dd>
                                    </div>
                                ))}
                            </dl>
                        </section>
                    )}
                    <section className="space-y-1">
                        <h3 className="font-medium">{t('moderation.ad.description')}</h3>
                        <p className="whitespace-pre-line text-sm">{ad.description}</p>
                    </section>
                    <section className="space-y-1">
                        <h3 className="font-medium">{t('moderation.ad.contact')}</h3>
                        <p className="text-sm">{[t('moderation.ad.chat'), ...ad.contact.phones, ad.contact.whatsapp ? t('moderation.ad.whatsapp') : null].filter(Boolean).join(' · ')}</p>
                    </section>
                </article>

                <div className="space-y-4">
                    <section className={panel}>
                        <h2 className="font-semibold">{t('moderation.decide.title')}</h2>
                        {ad.status !== 'pending_review' ? (
                            <p className="text-sm">
                                {t('moderation.decide.decided')} ({t(`moderation.statuses.${ad.status}`)})
                            </p>
                        ) : can_decide ? (
                            <>
                                <div className="flex flex-wrap gap-2">
                                    <button type="button" onClick={() => setOpen('approve')} className="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-700">
                                        {t('moderation.decide.approve')}
                                    </button>
                                    <button type="button" onClick={() => setOpen('return')} className={buttonClass}>
                                        {t('moderation.decide.return')}
                                    </button>
                                    <button type="button" onClick={() => setOpen('remove')} className="rounded-lg bg-red-700 px-3.5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-800">
                                        {t('moderation.decide.remove')}
                                    </button>
                                </div>
                                <p className="text-xs text-slate-500">{t('moderation.decide.shortcuts')}</p>
                                <div className="space-y-1">
                                    <label htmlFor={noteId} className="text-sm font-medium">
                                        {t('moderation.decide.internal_note')}
                                    </label>
                                    <textarea
                                        id={noteId}
                                        value={internalNote}
                                        onChange={(event) => setInternalNote(event.target.value)}
                                        maxLength={1000}
                                        rows={2}
                                        aria-describedby={`${noteId}-hint`}
                                        className="w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none text-sm dark:border-slate-700 dark:bg-slate-950"
                                    />
                                    <p id={`${noteId}-hint`} className="text-xs text-slate-500">
                                        {t('moderation.decide.internal_note_hint')}
                                    </p>
                                    {errors.internal_note && <p className="text-sm text-red-700 dark:text-red-400">{errors.internal_note}</p>}
                                </div>
                            </>
                        ) : (
                            <p className="text-sm">{t('moderation.decide.view_only')}</p>
                        )}
                    </section>

                    {ad.status === 'pending_review' && (
                        <section className={panel} aria-label={t('moderation.risk.title')}>
                            <h2 className="font-semibold">{t('moderation.risk.title')}</h2>
                            {!risk.checked ? (
                                <p className="text-sm font-medium text-red-800 dark:text-red-300">{t('moderation.risk.unchecked')}</p>
                            ) : risk.signals.length === 0 ? (
                                <p className="text-sm">{t('moderation.risk.none')}</p>
                            ) : (
                                <>
                                    <ul className="list-disc space-y-1 ps-5 text-sm">
                                        {risk.signals.map((signal, index) => (
                                            <li key={index}>
                                                {signal.text}
                                                {signal.links.length > 0 && (
                                                    <span className="flex flex-wrap gap-x-4">
                                                        {signal.links.map((link) => (
                                                            <Link key={link.url} href={link.url} className={linkClass}>
                                                                {link.label}
                                                            </Link>
                                                        ))}
                                                    </span>
                                                )}
                                                {signal.code && <span className="block text-slate-600 dark:text-slate-400">{t('moderation.risk.suggests', { code: signal.code, title: signal.code_title ?? '' })}</span>}
                                            </li>
                                        ))}
                                    </ul>
                                    <p className="text-xs text-slate-500">{t('moderation.risk.hint')}</p>
                                </>
                            )}
                        </section>
                    )}

                    <section className={panel}>
                        <h2 className="font-semibold">{t('moderation.seller.title')}</h2>
                        <p className="text-sm">
                            {ad.seller.name ?? t('moderation.seller.unnamed')} · {t(`moderation.seller_kinds.${ad.seller.kind}`)} · {t(`moderation.member_statuses.${ad.seller.status}`)}
                        </p>
                        {ad.seller.since && <p className="text-sm">{t('moderation.seller.since', { date: ad.seller.since })}</p>}
                        <p className={ad.seller.strikes > 0 ? 'text-sm font-medium text-red-800 dark:text-red-300' : 'text-sm'}>{t('moderation.seller.strikes', { count: ad.seller.strikes })}</p>
                        <SellerRiskPanel risk={ad.seller.risk} heading="h3" />
                        {ad.seller.member_url && (
                            <Link href={ad.seller.member_url} className={linkClass}>
                                {t('moderation.seller.open_member')}
                            </Link>
                        )}
                        <p className="text-sm">
                            {t('moderation.seller.ads')}: {ads.length > 0 ? ads.map(([status, count]) => `${t(`moderation.statuses.${status}`)} ${count}`).join(' · ') : t('moderation.seller.none')}
                        </p>
                        <div className="text-sm">
                            <p className="font-medium">{t('moderation.seller.decisions')}</p>
                            {ad.seller.decisions.length > 0 ? (
                                <ul className="list-disc ps-5">
                                    {ad.seller.decisions.map((decision, index) => (
                                        <li key={index}>
                                            {decision.at} · {t(`moderation.statuses.${decision.status}`)} · {decision.rule_code} {decision.title}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p>{t('moderation.seller.none')}</p>
                            )}
                        </div>
                    </section>

                    <section className={panel}>
                        <h2 className="font-semibold">{t('moderation.history')}</h2>
                        <ol className="space-y-1 text-sm">
                            {ad.history.map((change, index) => (
                                <li key={index}>
                                    {change.at} · {t(`moderation.statuses.${change.status}`)} · {t(`moderation.actors.${change.actor}`)}
                                    {change.rule_code && ` · ${change.rule_code}`}
                                    {change.note && <span className="block text-slate-600 dark:text-slate-400">{change.note}</span>}
                                </li>
                            ))}
                        </ol>
                    </section>
                </div>
            </div>

            <ConfirmDialog
                open={open === 'approve'}
                title={t('moderation.decide.approve_title')}
                message={t('moderation.decide.approve_message')}
                confirmLabel={t('moderation.decide.approve')}
                processing={processing}
                onConfirm={() => post(urls.approve, {})}
                onCancel={() => setOpen(null)}
            />
            <DecisionDialog
                open={open === 'return'}
                title={t('moderation.decide.return_title')}
                confirmLabel={t('moderation.decide.return')}
                tone="default"
                rules={rules.return}
                replies={replies}
                sellerLocale={ad.seller.locale}
                processing={processing}
                errors={errors}
                onConfirm={(ruleCode, reason) => post(urls.return, { rule_code: ruleCode, reason })}
                onCancel={() => setOpen(null)}
            />
            <DecisionDialog
                open={open === 'remove'}
                title={t('moderation.decide.remove_title')}
                confirmLabel={t('moderation.decide.remove')}
                tone="danger"
                rules={rules.remove}
                replies={replies}
                sellerLocale={ad.seller.locale}
                processing={processing}
                errors={errors}
                onConfirm={(ruleCode, reason) => post(urls.remove, { rule_code: ruleCode, reason })}
                onCancel={() => setOpen(null)}
            />
        </>
    );
}
