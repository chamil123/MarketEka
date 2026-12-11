import { Link } from '@inertiajs/react';
import { linkClass } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

export type Decision = {
    outcome: 'approve' | 'return' | 'remove';
    rule_code: string | null;
    rule_title: string | null;
    note_to_seller: string | null;
    internal_note: string | null;
    /** Null: the risk rules decided. */
    by: string | null;
    at: string;
};

const panel = 'space-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';

/**
 * A moderation decision as an appeal or a second look is about it (K-2-19): what was decided,
 * under which rule, what the seller read, the internal note, who decided and when, and a link to
 * the ad as buyers see it.
 */
export default function DecisionCard({ decision, adUrl }: { decision: Decision; adUrl: string | null }) {
    const t = useT();
    const outcome = t(`moderation.outcomes.${decision.outcome}`);

    return (
        <section className={panel}>
            <h2 className="font-semibold">{t('moderation.decision.title')}</h2>
            <p className="text-sm">
                {decision.by === null ? t('moderation.decision.by_rules', { outcome, at: decision.at }) : t('moderation.decision.by', { outcome, name: decision.by, at: decision.at })}
            </p>
            {decision.rule_code && (
                <p className="text-sm font-medium">
                    {decision.rule_code} {decision.rule_title}
                </p>
            )}
            {decision.note_to_seller && (
                <div className="text-sm">
                    <p className="font-medium">{t('moderation.decision.note_to_seller')}</p>
                    <p className="whitespace-pre-line">{decision.note_to_seller}</p>
                </div>
            )}
            {decision.internal_note && (
                <div className="text-sm">
                    <p className="font-medium">{t('moderation.decision.internal_note')}</p>
                    <p className="whitespace-pre-line text-slate-600 dark:text-slate-400">{decision.internal_note}</p>
                </div>
            )}
            {adUrl ? (
                <Link href={adUrl} className={linkClass}>
                    {t('moderation.decision.view_ad')}
                </Link>
            ) : (
                <p className="text-sm text-slate-600 dark:text-slate-400">{t('moderation.decision.ad_gone')}</p>
            )}
        </section>
    );
}
