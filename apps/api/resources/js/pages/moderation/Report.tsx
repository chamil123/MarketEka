import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import DecisionDialog, { type Rule } from '@/components/DecisionDialog';
import ReportDecisionDialog from '@/components/ReportDecisionDialog';
import type { Reply } from '@/lib/replies';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { reportAboutKey, waitingFirst, type ReportStatus, type ReportTarget } from '@/lib/reports';
import { useT } from '@/lib/useT';

type Member = { name: string; status: string | null; url: string | null };

type OneReport = {
    id: string;
    reason: string;
    severe: boolean;
    details: string | null;
    details_lang: string | null;
    status: ReportStatus;
    rule_code: string | null;
    outcome_note: string | null;
    handled_by: string | null;
    handled_at: string | null;
    created_at: string;
    reporter: Member;
};

type Message = { id: string; by_member: boolean; reported: boolean; name: string; text: string; image_url: string | null; lang: string | null; warnings: string[]; at: string };

type Props = {
    report: { id: string; target: ReportTarget; open: boolean; reports: OneReport[] };
    subject: Member & { strikes: number; against: { open: number; year: number; actioned: number } };
    conversation: { title: string; ad_url: string | null; messages: Message[]; earlier: Message[]; limit: number; cut: boolean } | null;
    ad: { title: string; status: string | null; url: string | null } | null;
    rules: { action: Rule[]; remove: Rule[] };
    can: { decide: boolean; remove: boolean };
    urls: { list: string; dismiss: string; action: string; remove: string };
    // Ready notes for the seller when the ad is removed from here (K-L-04), in the seller's language.
    replies: Reply[];
    seller_locale: string;
};

type Open = 'dismiss' | 'action' | 'remove' | null;

const panel = 'space-y-2 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';
const muted = 'text-sm text-slate-600 dark:text-slate-400';

/**
 * One case of the reports queue (K-4-08): what was reported as it is (the conversation's messages,
 * or the ad), every report on it, the member reported with their record, and the decision. Nothing
 * here changes what a member wrote (BR6). Opening this page is audited.
 */
export default function ModerationReport({ report, subject, conversation, ad, rules, can, urls, replies, seller_locale }: Props) {
    const t = useT();
    const [open, setOpen] = useState<Open>(null);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<{ rule_code?: string; note?: string; reason?: string }>({});

    const post = (url: string, data: Record<string, string>) =>
        router.post(url, data, {
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setOpen(null),
            onError: (e) => setErrors({ rule_code: e.rule_code, note: e.note, reason: e.reason }),
        });
    const choose = (which: Open) => {
        setErrors({});
        setOpen(which);
    };
    const title = conversation?.title ?? ad?.title ?? subject.name;
    const about = t(reportAboutKey(report.target), { title });

    return (
        <>
            <Head title={t('moderation.reports.one', { about })} />
            <Link href={urls.list} className={linkClass}>
                {t('moderation.reports.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{t('moderation.reports.one', { about })}</h1>
            <p className={muted}>{t('moderation.reports.viewed')}</p>

            <div className="grid gap-4 lg:grid-cols-[3fr_2fr]">
                {report.target === 'conversation' ? (
                    <Transcript conversation={conversation} />
                ) : report.target === 'ad' ? (
                    <AdPanel ad={ad} />
                ) : (
                    <section className={panel}>
                        <h2 className="font-semibold">{t('moderation.reports.member_target.title')}</h2>
                        <p className="text-sm">{t('moderation.reports.member_target.text')}</p>
                    </section>
                )}

                <div className="space-y-4">
                    <section className={panel} aria-labelledby="member-reported">
                        <h2 id="member-reported" className="font-semibold">
                            {t('moderation.reports.member.title')}
                        </h2>
                        <p className="font-medium">{subject.name}</p>
                        {subject.status && <p className="text-sm">{t('moderation.reports.member.status', { status: t(`moderation.member_statuses.${subject.status}`) })}</p>}
                        <p className="text-sm">{t('moderation.reports.member.strikes', { count: subject.strikes })}</p>
                        <p className="text-sm">{t('moderation.reports.member.against', { open: subject.against.open, year: subject.against.year, actioned: subject.against.actioned })}</p>
                        {subject.url && (
                            <Link href={subject.url} className={linkClass}>
                                {t('moderation.reports.member.open_page')}
                            </Link>
                        )}
                    </section>

                    <section className={panel} aria-labelledby="reports-on-it">
                        <h2 id="reports-on-it" className="font-semibold">
                            {t('moderation.reports.reports_title')}
                        </h2>
                        <ul className="divide-y divide-slate-200 dark:divide-slate-800">
                            {waitingFirst(report.reports).map((one) => (
                                <ReportItem key={one.id} report={one} />
                            ))}
                        </ul>
                    </section>
                </div>
            </div>

            <section className={panel} aria-labelledby="decision">
                <h2 id="decision" className="font-semibold">
                    {t('moderation.reports.decide.title')}
                </h2>
                {can.decide ? (
                    <>
                        <p className={`max-w-3xl ${muted}`}>{t('moderation.reports.decide.hint')}</p>
                        <div className="flex flex-wrap gap-2">
                            <button type="button" onClick={() => choose('dismiss')} className={buttonClass}>
                                {t('moderation.reports.decide.dismiss')}
                            </button>
                            <button type="button" onClick={() => choose('action')} className="rounded-lg bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-brand-700">
                                {t('moderation.reports.decide.action')}
                            </button>
                            {can.remove && (
                                <button type="button" onClick={() => choose('remove')} className="rounded-lg bg-red-700 px-3.5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-800">
                                    {t('moderation.reports.decide.remove')}
                                </button>
                            )}
                        </div>
                    </>
                ) : (
                    <p className="text-sm">{t('moderation.reports.decide.decided')}</p>
                )}
            </section>

            <ReportDecisionDialog
                open={open === 'dismiss'}
                title={t('moderation.reports.decide.dismiss_title')}
                message={t('moderation.reports.decide.dismiss_message')}
                confirmLabel={t('moderation.reports.decide.dismiss')}
                rules={null}
                processing={processing}
                errors={errors}
                onConfirm={(_, note) => post(urls.dismiss, { note })}
                onCancel={() => setOpen(null)}
            />
            <ReportDecisionDialog
                open={open === 'action'}
                title={t('moderation.reports.decide.action_title')}
                message={t('moderation.reports.decide.action_message')}
                confirmLabel={t('moderation.reports.decide.action')}
                rules={rules.action}
                processing={processing}
                errors={errors}
                onConfirm={(ruleCode, note) => post(urls.action, { rule_code: ruleCode ?? '', note })}
                onCancel={() => setOpen(null)}
            />
            {can.remove && (
                <DecisionDialog
                    open={open === 'remove'}
                    title={t('moderation.reports.decide.remove_title')}
                    confirmLabel={t('moderation.reports.decide.remove')}
                    tone="danger"
                    rules={rules.remove}
                    replies={replies}
                    sellerLocale={seller_locale}
                    processing={processing}
                    errors={{ rule_code: errors.rule_code, reason: errors.reason ?? errors.note }}
                    onConfirm={(ruleCode, reason) => post(urls.remove, { rule_code: ruleCode, reason })}
                    onCancel={() => setOpen(null)}
                />
            )}
        </>
    );
}

/** One message as it was written: the reported member's stand out, and one reported on its own says so (K-4-08). */
function TranscriptItem({ message }: { message: Message }) {
    const t = useT();
    return (
        <li
            className={`rounded-md border-s-4 px-3 py-2 ${
                message.by_member ? 'border-amber-500 bg-amber-50 dark:bg-amber-950/40' : 'border-slate-300 bg-slate-50 dark:border-slate-700 dark:bg-slate-800/50'
            } ${message.reported ? 'ring-2 ring-red-700 dark:ring-red-400' : ''}`}
        >
            <p className={muted}>
                <span className="font-medium text-slate-900 dark:text-slate-100">{message.name}</span>
                {message.by_member && <> · {t('moderation.reports.conversation.member')}</>} · {message.at}
                {message.reported && <span className="font-semibold text-red-800 dark:text-red-300"> · {t('moderation.reports.conversation.reported')}</span>}
            </p>
            {message.image_url ? (
                // A photo sent in the conversation (K-5-12): private, shown here only.
                <img
                    src={message.image_url}
                    alt={t('moderation.reports.conversation.photo', { name: message.name })}
                    className="max-h-96 max-w-full rounded-md border border-slate-200 object-contain dark:border-slate-700"
                    referrerPolicy="no-referrer"
                    loading="lazy"
                />
            ) : (
                <p lang={message.lang ?? undefined} className="whitespace-pre-line">
                    {message.text}
                </p>
            )}
            {message.warnings.length > 0 && <p className="text-xs font-medium text-amber-800 dark:text-amber-300">{t('moderation.reports.conversation.warned', { keys: message.warnings.join(', ') })}</p>}
        </li>
    );
}

/** The conversation as it was written, oldest first; the reported member's messages stand out. */
function Transcript({ conversation }: { conversation: Props['conversation'] }) {
    const t = useT();
    if (conversation === null) {
        return (
            <section className={panel}>
                <p className="text-sm">{t('moderation.reports.conversation.gone')}</p>
            </section>
        );
    }

    return (
        <section className={panel} aria-labelledby="transcript">
            <h2 id="transcript" className="font-semibold">
                {t('moderation.reports.conversation.title')}
            </h2>
            <p className="text-sm">
                {conversation.ad_url ? (
                    <Link href={conversation.ad_url} className={linkClass}>
                        {t('moderation.reports.conversation.about', { title: conversation.title })}
                    </Link>
                ) : (
                    t('moderation.reports.conversation.about', { title: conversation.title })
                )}
            </p>
            {conversation.earlier.length > 0 && (
                <>
                    <p className="text-sm font-medium">{t('moderation.reports.conversation.earlier')}</p>
                    <ol className="space-y-2">
                        {conversation.earlier.map((message) => (
                            <TranscriptItem key={message.id} message={message} />
                        ))}
                    </ol>
                </>
            )}
            {conversation.cut && <p className={muted}>{t('moderation.reports.conversation.cut', { count: conversation.limit })}</p>}
            {conversation.messages.length === 0 ? (
                <p className="text-sm">{t('moderation.reports.conversation.empty')}</p>
            ) : (
                <ol className="max-h-[70vh] space-y-2 overflow-y-auto">
                    {conversation.messages.map((message) => (
                        <TranscriptItem key={message.id} message={message} />
                    ))}
                </ol>
            )}
        </section>
    );
}

/** The reported ad: its state now, and its console, where staff see it as buyers do. */
function AdPanel({ ad }: { ad: Props['ad'] }) {
    const t = useT();

    return (
        <section className={panel} aria-labelledby="reported-ad">
            <h2 id="reported-ad" className="font-semibold">
                {t('moderation.reports.ad.title')}
            </h2>
            {ad === null || ad.status === null ? (
                <p className="text-sm">{t('moderation.reports.ad.gone')}</p>
            ) : (
                <>
                    <p className="font-medium">{ad.title}</p>
                    <p className="text-sm">{t('moderation.reports.ad.status', { status: t(`moderation.statuses.${ad.status}`) })}</p>
                    {ad.url && (
                        <Link href={ad.url} className={linkClass}>
                            {t('moderation.reports.ad.open')}
                        </Link>
                    )}
                </>
            )}
        </section>
    );
}

/** One member's report: their reason and words, and, once decided, what was decided. */
function ReportItem({ report }: { report: OneReport }) {
    const t = useT();
    const status = t(`moderation.reports.statuses.${report.status}`);

    return (
        <li className="space-y-1 py-2 text-sm">
            <p className="flex flex-wrap items-center gap-2">
                {report.severe && (
                    <span className="rounded bg-red-100 px-1.5 py-0.5 text-xs font-semibold text-red-800 dark:bg-red-950 dark:text-red-200">{t('moderation.reports.severe')}</span>
                )}
                <span className="font-medium">{report.reason}</span>
                <span className={muted}>· {status}</span>
            </p>
            <p className={muted}>
                {report.reporter.url ? (
                    <Link href={report.reporter.url} className={linkClass}>
                        {report.reporter.name}
                    </Link>
                ) : (
                    report.reporter.name
                )}
                {' · '}
                {report.created_at}
            </p>
            {report.details && (
                <blockquote className="border-s-2 border-slate-300 ps-2 dark:border-slate-700">
                    <span className="sr-only">{t('moderation.reports.their_words')}: </span>
                    <span lang={report.details_lang ?? undefined} className="whitespace-pre-line">
                        {report.details}
                    </span>
                </blockquote>
            )}
            {report.status !== 'open' && (
                <p className={muted}>
                    {t('moderation.reports.handled', { status, name: report.handled_by ?? '', at: report.handled_at ?? '' })}
                    {report.rule_code && <> · {t('moderation.reports.rule', { code: report.rule_code })}</>}
                </p>
            )}
            {report.outcome_note && <p className="whitespace-pre-line text-slate-700 dark:text-slate-300">{report.outcome_note}</p>}
        </li>
    );
}
