import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import DecisionCard, { type Decision } from '@/components/DecisionCard';
import ReadyNotes from '@/components/ReadyNotes';
import ConfirmDialog from '@/kit/ConfirmDialog';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { repliesFor, type Reply } from '@/lib/replies';
import { useT } from '@/lib/useT';

type Props = {
    appeal: {
        id: number;
        status: 'open' | 'upheld' | 'overturned' | 'withdrawn';
        text: string;
        sent_at: string;
        decided_at: string | null;
        outcome_note: string | null;
        reviewed_by: string | null;
        title: string;
        decision: Decision;
    };
    own_decision: boolean;
    can_decide: boolean;
    urls: { ad: string | null; uphold: string; overturn: string; list: string };
    // Ready notes for the decision's rule (K-L-04), in the seller's language, for upholding it.
    replies: Reply[];
    seller_locale: string;
};

type Open = 'uphold' | 'overturn' | null;

const panel = 'space-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';

/**
 * One appeal (K-2-19): what the seller wrote, the decision it is about, and, for a moderator who
 * did not make that decision, uphold (a sentence for the seller, from the rule's ready notes or
 * typed) or overturn (the ad goes live).
 */
export default function ModerationAppeal({ appeal, own_decision, can_decide, urls, replies, seller_locale }: Props) {
    const t = useT();
    const [open, setOpen] = useState<Open>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const post = (url: string, note: string) =>
        router.post(url, { note }, {
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setOpen(null),
            onError: (errors) => setError(errors.note ?? errors.reason),
        });
    const status = t(`moderation.appeals.statuses.${appeal.status}`);

    return (
        <>
            <Head title={t('moderation.appeals.one', { title: appeal.title })} />
            <Link href={urls.list} className={linkClass}>
                {t('moderation.appeals.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{t('moderation.appeals.one', { title: appeal.title })}</h1>
            <p className="text-sm font-medium">{status}</p>

            <div className="grid gap-4 lg:grid-cols-2">
                <section className={panel}>
                    <h2 className="font-semibold">{t('moderation.appeals.seller_wrote', { at: appeal.sent_at })}</h2>
                    <p className="whitespace-pre-line text-sm">{appeal.text}</p>
                </section>
                <DecisionCard decision={appeal.decision} adUrl={urls.ad} />
            </div>

            <section className={panel}>
                <h2 className="font-semibold">{t('moderation.decide.title')}</h2>
                {appeal.status !== 'open' ? (
                    <>
                        <p className="text-sm">
                            {appeal.reviewed_by
                                ? t('moderation.appeals.decided', { status, name: appeal.reviewed_by, at: appeal.decided_at ?? '' })
                                : t('moderation.appeals.closed', { status, at: appeal.decided_at ?? '' })}
                        </p>
                        {appeal.outcome_note && (
                            <div className="text-sm">
                                <p className="font-medium">{t('moderation.appeals.answer')}</p>
                                <p className="whitespace-pre-line">{appeal.outcome_note}</p>
                            </div>
                        )}
                    </>
                ) : own_decision ? (
                    <p className="text-sm">{t('moderation.appeals.own')}</p>
                ) : can_decide ? (
                    <div className="flex flex-wrap gap-2">
                        <button type="button" onClick={() => setOpen('uphold')} className={buttonClass}>
                            {t('moderation.appeals.uphold')}
                        </button>
                        <button type="button" onClick={() => setOpen('overturn')} className="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-700">
                            {t('moderation.appeals.overturn')}
                        </button>
                    </div>
                ) : (
                    <p className="text-sm">{t('moderation.appeals.view_only')}</p>
                )}
            </section>

            <ConfirmDialog
                open={open === 'uphold'}
                title={t('moderation.appeals.uphold_title')}
                message={t('moderation.appeals.uphold_message')}
                confirmLabel={t('moderation.appeals.uphold')}
                requireReason
                processing={processing}
                error={error}
                onConfirm={(note) => post(urls.uphold, note)}
                onCancel={() => setOpen(null)}
                beforeReason={(fill) => <ReadyNotes replies={repliesFor(replies, appeal.decision.rule_code)} sellerLocale={seller_locale} onUse={fill} />}
            />
            <ConfirmDialog
                open={open === 'overturn'}
                title={t('moderation.appeals.overturn_title')}
                message={t('moderation.appeals.overturn_message')}
                confirmLabel={t('moderation.appeals.overturn')}
                requireReason
                processing={processing}
                error={error}
                onConfirm={(note) => post(urls.overturn, note)}
                onCancel={() => setOpen(null)}
            />
        </>
    );
}
