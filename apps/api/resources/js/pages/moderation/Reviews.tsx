import { Head, Link, router } from '@inertiajs/react';
import { useId, useState } from 'react';
import type { Rule } from '@/components/DecisionDialog';
import ConfirmDialog from '@/kit/ConfirmDialog';
import { buttonClass, linkClass } from '@/lib/catalogue';
import { reviewQueues, starsOf, type ReviewQueue, type StaffReviewRow } from '@/lib/reviews';
import { useT } from '@/lib/useT';

type Props = {
    queue: ReviewQueue;
    counts: Record<ReviewQueue, number>;
    reviews: { rows: StaffReviewRow[]; page: number; last_page: number; total: number };
    rules: Rule[];
    urls: { queues: Record<ReviewQueue, string>; page: string };
};

const panel = 'space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900';

/**
 * Members' reviews of sellers that need a person (K-5-09): held by a check, reported, or hidden.
 * Publish, keep, or hide under a review rule with a reason. The words and the stars are shown as
 * written and cannot be changed here (BR6).
 */
export default function ModerationReviews({ queue, counts, reviews, rules, urls }: Props) {
    const t = useT();
    const [hiding, setHiding] = useState<StaffReviewRow | null>(null);
    const [rule, setRule] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const ruleId = useId();

    const post = (url: string, data: Record<string, string> = {}) =>
        router.post(url, data, {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => setProcessing(false),
            onSuccess: () => setHiding(null),
            onError: (errors) => setError(errors.rule_code ?? errors.reason),
        });
    const pageUrl = (page: number) => `${urls.page}${urls.page.includes('?') ? '&' : '?'}page=${page}`;

    return (
        <>
            <Head title={t('moderation.reviews.title')} />
            <h1 className="text-2xl font-semibold">{t('moderation.reviews.title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('moderation.reviews.intro')}</p>

            <nav aria-label={t('moderation.reviews.title')} className="flex flex-wrap gap-2">
                {reviewQueues.map((name) => (
                    <Link
                        key={name}
                        href={urls.queues[name]}
                        aria-current={name === queue ? 'page' : undefined}
                        className={`rounded-full border px-3 py-1.5 text-sm font-medium ${name === queue ? 'border-brand-600 bg-brand-50 text-brand-800 dark:bg-brand-950 dark:text-brand-200' : 'border-slate-200 bg-white hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800'}`}
                    >
                        {t(`moderation.reviews.queues.${name}`, { count: counts[name] })}
                    </Link>
                ))}
            </nav>

            {reviews.total === 0 && <p className="text-sm">{t(`moderation.reviews.empty.${queue}`)}</p>}

            <ul className="space-y-4">
                {reviews.rows.map((review) => (
                    <li key={review.id} className={panel}>
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <p className="text-lg font-semibold" aria-label={t('moderation.reviews.stars', { rating: review.rating })}>
                                <span aria-hidden="true">{starsOf(review.rating)}</span>
                            </p>
                            <p className="text-sm text-slate-600 dark:text-slate-400">{t('moderation.reviews.written', { at: review.written_at })}</p>
                        </div>
                        {review.tags.length > 0 && <p className="text-sm">{review.tags.join(' · ')}</p>}
                        {review.body !== null && (
                            <p lang={review.lang ?? undefined} className="whitespace-pre-line">
                                {review.body}
                            </p>
                        )}
                        {review.reply !== null && (
                            <div className="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800">
                                <p className="font-medium">{t('moderation.reviews.reply')}</p>
                                <p className="whitespace-pre-line">{review.reply}</p>
                            </div>
                        )}

                        <dl className="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                            <div>
                                <dt className="font-medium">{t('moderation.reviews.about')}</dt>
                                <dd>
                                    {review.ad ? (
                                        <Link href={review.ad.url} className={linkClass}>
                                            {review.ad.title}
                                        </Link>
                                    ) : (
                                        t('moderation.reviews.ad_gone')
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="font-medium">{t('moderation.reviews.seller')}</dt>
                                <dd>
                                    {review.seller ? (
                                        <Link href={review.seller.url} className={linkClass}>
                                            {review.seller.name || '—'}
                                        </Link>
                                    ) : (
                                        '—'
                                    )}
                                </dd>
                            </div>
                            <div>
                                <dt className="font-medium">{t('moderation.reviews.reviewer')}</dt>
                                <dd>
                                    {review.reviewer ? (
                                        <Link href={review.reviewer.url} className={linkClass}>
                                            {review.reviewer.name || '—'}
                                        </Link>
                                    ) : (
                                        t('moderation.reviews.reviewer_gone')
                                    )}
                                    {' · '}
                                    {t(`moderation.reviews.evidence.${review.evidence}`)}
                                </dd>
                            </div>
                            <div>
                                {review.hold !== null && review.status === 'held' && <p>{t('moderation.reviews.hold', { reason: review.hold })}</p>}
                                {review.reported_at !== null && <p>{t('moderation.reviews.reports', { count: review.reports, at: review.reported_at })}</p>}
                                {review.rule !== null && review.status === 'hidden' && (
                                    <p>{t('moderation.reviews.hidden_under', { code: review.rule.code, title: review.rule.title, at: review.decided_at ?? '' })}</p>
                                )}
                            </div>
                        </dl>

                        <div className="flex flex-wrap gap-2">
                            {review.status !== 'published' && (
                                <button type="button" disabled={processing} onClick={() => post(review.urls.publish)} className={buttonClass}>
                                    {t('moderation.reviews.publish')}
                                </button>
                            )}
                            {review.status === 'published' && review.reported_at !== null && (
                                <button type="button" disabled={processing} onClick={() => post(review.urls.keep)} className={buttonClass}>
                                    {t('moderation.reviews.keep')}
                                </button>
                            )}
                            {review.status !== 'hidden' && (
                                <button
                                    type="button"
                                    disabled={processing}
                                    onClick={() => {
                                        setRule('');
                                        setError(undefined);
                                        setHiding(review);
                                    }}
                                    className="rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-red-800 disabled:opacity-50"
                                >
                                    {t('moderation.reviews.hide')}
                                </button>
                            )}
                        </div>
                    </li>
                ))}
            </ul>

            {reviews.last_page > 1 && (
                <nav aria-label={t('ui.table.pages')} className="flex items-center gap-3 text-sm">
                    {reviews.page > 1 && (
                        <Link href={pageUrl(reviews.page - 1)} className={linkClass}>
                            {t('ui.table.previous')}
                        </Link>
                    )}
                    <span>{t('moderation.reviews.page', { page: reviews.page, last: reviews.last_page })}</span>
                    {reviews.page < reviews.last_page && (
                        <Link href={pageUrl(reviews.page + 1)} className={linkClass}>
                            {t('ui.table.next')}
                        </Link>
                    )}
                </nav>
            )}

            <ConfirmDialog
                open={hiding !== null}
                title={t('moderation.reviews.hide_title')}
                message={t('moderation.reviews.hide_message')}
                confirmLabel={t('moderation.reviews.hide')}
                tone="danger"
                requireReason
                processing={processing}
                error={error}
                onConfirm={(reason) => hiding && rule !== '' && post(hiding.urls.hide, { rule_code: rule, reason })}
                onCancel={() => setHiding(null)}
                beforeReason={() => (
                    <div className="space-y-1">
                        <label htmlFor={ruleId} className="block text-sm font-medium">
                            {t('moderation.reviews.rule')}
                        </label>
                        <select
                            id={ruleId}
                            value={rule}
                            onChange={(e) => setRule(e.target.value)}
                            required
                            className="w-full rounded-lg border bg-white px-3 py-2 shadow-xs focus:ring-3 focus:ring-brand-600/20 focus:outline-none dark:border-slate-700 dark:bg-slate-950"
                        >
                            <option value="">{t('moderation.reviews.choose_rule')}</option>
                            {rules.map((one) => (
                                <option key={one.code} value={one.code}>
                                    {one.code} · {one.title}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
            />
        </>
    );
}
