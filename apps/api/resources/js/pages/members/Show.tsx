import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import CreditsPanel, { type Credits } from '@/components/CreditsPanel';
import type { Rule } from '@/components/DecisionDialog';
import SanctionDialog from '@/components/SanctionDialog';
import SellerRiskPanel from '@/components/SellerRiskPanel';
import ConfirmDialog from '@/kit/ConfirmDialog';
import { buttonClass, linkClass } from '@/lib/catalogue';
import type { SellerRisk } from '@/lib/moderation';
import { useT } from '@/lib/useT';

type Sanction = {
    id: number;
    type: 'warning' | 'posting_block' | 'suspension' | 'ban';
    rule_code: string | null;
    rule_title: string | null;
    reason: string | null;
    by: string | null;
    starts_at: string;
    ends_at: string | null;
    lifted_at: string | null;
    lifted_by: string | null;
    lift_reason: string | null;
    pauses_ads: boolean;
    active: boolean;
    can_lift: boolean;
    lift_url: string;
};

type Props = {
    member: {
        public_id: string;
        name: string | null;
        email: string | null;
        kind: string;
        status: string;
        created_at: string;
        last_seen_at: string | null;
        posting_blocked_until: string | null;
        sessions: number;
        phones: { number: string; verified: boolean; primary: boolean; released: boolean }[];
    };
    ads: Record<string, number>;
    /** K-7-10: points from plain rules; it informs, and nothing on the page acts on it. */
    risk: SellerRisk;
    strikes: { count: number; ban_review: boolean; items: { rule_code: string; rule_title: string | null; at: string; until: string }[] };
    sanctions: Sanction[];
    credits: Credits | null;
    rules: Rule[];
    can: { warn: boolean; suspend: boolean; ban: boolean; end_sessions: boolean };
    urls: { warn: string; suspend: string; ban: string; end_sessions: string; release_phone: string; list: string };
};

type Open = 'warn' | 'suspend' | 'ban' | 'end_sessions' | { lift: Sanction } | { release: string } | null;

const panel = 'space-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';
const alert = 'text-sm font-medium text-red-800 dark:text-red-300';

/**
 * One member (K-2-21): their account, numbers, ads, strikes and sanctions, and the actions staff
 * may take on it, each under a rule and with a reason. Nothing here changes what they wrote.
 */
export default function MembersShow({ member, ads, risk, strikes, sanctions, credits, rules, can, urls }: Props) {
    const t = useT();
    const [open, setOpen] = useState<Open>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const post = (url: string, data: Record<string, string>) =>
        router.post(url, data, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => {
                setOpen(null);
                setErrors({});
            },
            onError: (e) => setErrors(e),
        });
    const adCounts = Object.entries(ads);
    const any = can.warn || can.suspend || can.ban || can.end_sessions;

    return (
        <>
            <Head title={member.name ?? t('members.unnamed')} />
            <Link href={urls.list} className={linkClass}>
                {t('members.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{member.name ?? t('members.unnamed')}</h1>
            <p className={member.status === 'active' ? 'text-sm' : alert}>
                {t(`members.kinds.${member.kind}`)} · {t(`members.statuses.${member.status}`)}
                {member.posting_blocked_until && ` · ${t('members.profile.posting_blocked', { date: member.posting_blocked_until })}`}
            </p>

            <div className="grid gap-4 lg:grid-cols-2">
                <section className={panel}>
                    <h2 className="font-semibold">{t('members.profile.title')}</h2>
                    <p className="text-sm">{t('members.profile.joined', { date: member.created_at })}</p>
                    <p className="text-sm">{member.last_seen_at ? t('members.profile.last_seen', { date: member.last_seen_at }) : t('members.profile.never')}</p>
                    {member.email && (
                        <p className="text-sm">
                            {t('members.profile.email')}: {member.email}
                        </p>
                    )}
                    <p className="text-sm">{t('members.profile.sessions', { count: member.sessions })}</p>
                    <h3 className="pt-2 font-medium">{t('members.phones.title')}</h3>
                    {member.phones.length === 0 ? (
                        <p className="text-sm">{t('members.phones.none')}</p>
                    ) : (
                        <ul className="list-disc ps-5 text-sm">
                            {member.phones.map((phone) => (
                                <li key={phone.number} className={phone.released ? 'text-slate-500' : ''}>
                                    {phone.number}
                                    {[phone.verified && t('members.phones.verified'), phone.primary && t('members.phones.primary'), phone.released && t('members.phones.released')].filter(Boolean).map((label) => ` · ${label}`)}
                                    {can.end_sessions && phone.verified && !phone.released && (
                                        <button type="button" onClick={() => setOpen({ release: phone.number })} className={`ms-2 ${linkClass}`}>
                                            {t('members.phones.release')}
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    {errors.phone && <p className={alert}>{errors.phone}</p>}
                    <h3 className="pt-2 font-medium">{t('members.ads.title')}</h3>
                    <p className="text-sm">{adCounts.length > 0 ? adCounts.map(([status, count]) => `${t(`moderation.statuses.${status}`)} ${count}`).join(' · ') : t('members.ads.none')}</p>
                </section>

                <section className={panel}>
                    <h2 className="font-semibold">{t('members.strikes.title')}</h2>
                    <p className={strikes.count > 0 ? alert : 'text-sm'}>{t('members.strikes.count', { count: strikes.count })}</p>
                    {strikes.ban_review && <p className={alert}>{t('members.strikes.ban_review')}</p>}
                    {strikes.items.length > 0 ? (
                        <ul className="list-disc ps-5 text-sm">
                            {strikes.items.map((item) => (
                                <li key={`${item.rule_code}-${item.at}`}>{t('members.strikes.item', { code: item.rule_code, title: item.rule_title ?? '', at: item.at, until: item.until })}</li>
                            ))}
                        </ul>
                    ) : (
                        <p className="text-sm">{t('members.strikes.none')}</p>
                    )}
                    <p className="text-xs text-slate-500">{t('members.strikes.intro')}</p>
                </section>
            </div>

            <section className={panel}>
                <SellerRiskPanel risk={risk} />
            </section>

            <section className={panel}>
                <h2 className="font-semibold">{t('members.actions.title')}</h2>
                {any ? (
                    <div className="flex flex-wrap gap-2">
                        {can.warn && (
                            <button type="button" onClick={() => setOpen('warn')} className={buttonClass}>
                                {t('members.actions.warn')}
                            </button>
                        )}
                        {can.suspend && member.status === 'active' && (
                            <button type="button" onClick={() => setOpen('suspend')} className={buttonClass}>
                                {t('members.actions.suspend')}
                            </button>
                        )}
                        {can.ban && member.status !== 'banned' && (
                            <button type="button" onClick={() => setOpen('ban')} className="rounded-lg bg-red-700 px-3.5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-800">
                                {t('members.actions.ban')}
                            </button>
                        )}
                        {can.end_sessions && member.sessions > 0 && (
                            <button type="button" onClick={() => setOpen('end_sessions')} className={buttonClass}>
                                {t('members.actions.end_sessions')}
                            </button>
                        )}
                    </div>
                ) : (
                    <p className="text-sm">{t('members.actions.view_only')}</p>
                )}
            </section>

            <section className={panel}>
                <h2 className="font-semibold">{t('members.sanctions.title')}</h2>
                {sanctions.length === 0 ? (
                    <p className="text-sm">{t('members.sanctions.none')}</p>
                ) : (
                    <ol className="space-y-3 text-sm">
                        {sanctions.map((sanction) => {
                            const type = t(`members.sanctions.types.${sanction.pauses_ads ? 'posting_block_paused' : sanction.type}`);
                            return (
                                <li key={sanction.id} className="space-y-1">
                                    <p className="font-medium">
                                        {sanction.by ? t('members.sanctions.by', { type, name: sanction.by, at: sanction.starts_at }) : t('members.sanctions.automatic', { type, at: sanction.starts_at })}
                                        {sanction.type !== 'warning' && ` · ${sanction.ends_at ? t('members.sanctions.until', { date: sanction.ends_at }) : t('members.sanctions.until_lifted')}`}
                                        {sanction.active && <span className="ms-2 text-red-800 dark:text-red-300">{t('members.sanctions.active')}</span>}
                                    </p>
                                    {sanction.rule_code && (
                                        <p>
                                            {sanction.rule_code} {sanction.rule_title}
                                        </p>
                                    )}
                                    {sanction.reason && <p className="whitespace-pre-line text-slate-600 dark:text-slate-400">{sanction.reason}</p>}
                                    {sanction.lifted_at &&
                                        (sanction.lifted_by ? (
                                            <p>
                                                {t('members.sanctions.lifted', { name: sanction.lifted_by, at: sanction.lifted_at })}
                                                {sanction.lift_reason && `: ${sanction.lift_reason}`}
                                            </p>
                                        ) : (
                                            <p>{t('members.sanctions.ended', { at: sanction.lifted_at })}</p>
                                        ))}
                                    {sanction.can_lift && (
                                        <button type="button" onClick={() => setOpen({ lift: sanction })} className={buttonClass}>
                                            {t('members.sanctions.lift')}
                                        </button>
                                    )}
                                </li>
                            );
                        })}
                    </ol>
                )}
            </section>

            {credits && <CreditsPanel credits={credits} />}

            <SanctionDialog
                open={open === 'warn'}
                title={t('members.actions.warn_title')}
                effect={t('members.actions.warn_effect')}
                confirmLabel={t('members.actions.warn')}
                rules={rules}
                processing={processing}
                errors={errors}
                onConfirm={(input) => post(urls.warn, input)}
                onCancel={() => setOpen(null)}
            />
            <SanctionDialog
                open={open === 'suspend'}
                title={t('members.actions.suspend_title')}
                effect={t('members.actions.suspend_effect')}
                confirmLabel={t('members.actions.suspend')}
                rules={rules}
                withDays
                processing={processing}
                errors={errors}
                onConfirm={(input) => post(urls.suspend, input)}
                onCancel={() => setOpen(null)}
            />
            <SanctionDialog
                open={open === 'ban'}
                title={t('members.actions.ban_title')}
                effect={t('members.actions.ban_effect')}
                confirmLabel={t('members.actions.ban')}
                rules={rules}
                processing={processing}
                errors={errors}
                onConfirm={(input) => post(urls.ban, input)}
                onCancel={() => setOpen(null)}
            />
            <ConfirmDialog
                open={open === 'end_sessions'}
                title={t('members.actions.end_sessions_title')}
                message={t('members.actions.end_sessions_message')}
                confirmLabel={t('members.actions.end_sessions')}
                requireReason
                processing={processing}
                error={errors.reason}
                onConfirm={(reason) => post(urls.end_sessions, { reason })}
                onCancel={() => setOpen(null)}
            />
            <ConfirmDialog
                open={typeof open === 'object' && open !== null && 'release' in open}
                title={t('members.phones.release_title', { number: typeof open === 'object' && open !== null && 'release' in open ? open.release : '' })}
                message={t('members.phones.release_message')}
                confirmLabel={t('members.phones.release')}
                requireReason
                processing={processing}
                error={errors.reason}
                onConfirm={(reason) => {
                    if (typeof open === 'object' && open !== null && 'release' in open) post(urls.release_phone, { phone: open.release, reason });
                }}
                onCancel={() => setOpen(null)}
            />
            <ConfirmDialog
                open={typeof open === 'object' && open !== null && 'lift' in open}
                title={t('members.sanctions.lift_title')}
                message={t('members.sanctions.lift_message')}
                confirmLabel={t('members.sanctions.lift')}
                requireReason
                processing={processing}
                error={errors.reason}
                onConfirm={(reason) => {
                    if (typeof open === 'object' && open !== null && 'lift' in open) post(open.lift.lift_url, { reason });
                }}
                onCancel={() => setOpen(null)}
            />
        </>
    );
}
