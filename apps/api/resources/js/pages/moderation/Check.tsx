import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import DecisionCard, { type Decision } from '@/components/DecisionCard';
import DecisionDialog, { type Rule } from '@/components/DecisionDialog';
import ConfirmDialog from '@/kit/ConfirmDialog';
import type { Reply } from '@/lib/replies';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

type Props = {
    check: {
        id: number;
        kind: 'second_review' | 'sample';
        status: 'open' | 'confirmed' | 'reversed' | 'closed';
        note: string | null;
        checked_by: string | null;
        created_at: string;
        checked_at: string | null;
        title: string;
        listing_status: string;
        decision: Decision;
    };
    own_decision: boolean;
    can_decide: boolean;
    rules: Rule[];
    urls: { ad: string | null; confirm: string; reverse: string; list: string };
    // Ready notes for the seller when a sampled ad is removed (K-L-04), in the seller's language.
    replies: Reply[];
    seller_locale: string;
};

type Open = 'confirm' | 'reverse' | null;

const panel = 'space-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';

/**
 * One second look (K-2-19): the decision, the ad as it is now, and for someone who did not make
 * the decision, confirm or reverse. Reversing a severe removal puts the ad live; reversing a
 * sampled approval removes the ad with a rule.
 */
export default function ModerationCheck({ check, own_decision, can_decide, rules, urls, replies, seller_locale }: Props) {
    const t = useT();
    const [open, setOpen] = useState<Open>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<{ rule_code?: string; reason?: string }>({});

    const post = (url: string, data: Record<string, string>) =>
        router.post(url, data, {
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setOpen(null),
            onError: (e) => setErrors({ rule_code: e.rule_code, reason: e.note ?? e.reason }),
        });
    const status = t(`moderation.checks.statuses.${check.status}`);
    const sample = check.kind === 'sample';

    return (
        <>
            <Head title={t('moderation.checks.one', { title: check.title })} />
            <Link href={urls.list} className={linkClass}>
                {t('moderation.checks.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{t('moderation.checks.one', { title: check.title })}</h1>
            <p className="text-sm">
                {t(`moderation.checks.kinds.${check.kind}`)} · {status} · {t('moderation.checks.ad_now', { status: t(`moderation.statuses.${check.listing_status}`) })}
            </p>

            <DecisionCard decision={check.decision} adUrl={urls.ad} />

            <section className={panel}>
                <h2 className="font-semibold">{t('moderation.decide.title')}</h2>
                {check.status !== 'open' ? (
                    <>
                        <p className="text-sm">
                            {check.checked_by
                                ? t('moderation.checks.checked', { status, name: check.checked_by, at: check.checked_at ?? '' })
                                : t('moderation.checks.closed', { status, at: check.checked_at ?? '' })}
                        </p>
                        {check.note && <p className="whitespace-pre-line text-sm">{check.note}</p>}
                    </>
                ) : own_decision ? (
                    <p className="text-sm">{t('moderation.checks.own')}</p>
                ) : can_decide ? (
                    <div className="flex flex-wrap gap-2">
                        <button type="button" onClick={() => setOpen('confirm')} className="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-700">
                            {t('moderation.checks.confirm')}
                        </button>
                        <button type="button" onClick={() => setOpen('reverse')} className={sample ? 'rounded-lg bg-red-700 px-3.5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-800' : buttonClass}>
                            {sample ? t('moderation.checks.reverse_sample') : t('moderation.checks.reverse_second_review')}
                        </button>
                    </div>
                ) : (
                    <p className="text-sm">{t('moderation.checks.view_only')}</p>
                )}
            </section>

            <ConfirmDialog
                open={open === 'confirm'}
                title={t('moderation.checks.confirm_title')}
                message={t('moderation.checks.confirm_message')}
                confirmLabel={t('moderation.checks.confirm')}
                processing={processing}
                onConfirm={() => post(urls.confirm, {})}
                onCancel={() => setOpen(null)}
            />
            {sample ? (
                <DecisionDialog
                    open={open === 'reverse'}
                    title={t('moderation.checks.reverse_sample_title')}
                    confirmLabel={t('moderation.checks.reverse_sample')}
                    tone="danger"
                    rules={rules}
                    replies={replies}
                    sellerLocale={seller_locale}
                    processing={processing}
                    errors={errors}
                    onConfirm={(ruleCode, note) => post(urls.reverse, { rule_code: ruleCode, note })}
                    onCancel={() => setOpen(null)}
                />
            ) : (
                <ConfirmDialog
                    open={open === 'reverse'}
                    title={t('moderation.checks.reverse_second_review_title')}
                    message={t('moderation.checks.reverse_second_review_message')}
                    confirmLabel={t('moderation.checks.reverse_second_review')}
                    requireReason
                    processing={processing}
                    error={errors.reason}
                    onConfirm={(note) => post(urls.reverse, { note })}
                    onCancel={() => setOpen(null)}
                />
            )}
        </>
    );
}
