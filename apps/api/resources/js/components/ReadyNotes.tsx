import { usePage } from '@inertiajs/react';
import { useId } from 'react';
import { languageOf, type Reply } from '@/lib/replies';
import { useT } from '@/lib/useT';

type Props = {
    /** The replies to offer, in order (repliesFor()); nothing is drawn without any. */
    replies: Reply[];
    /** The language the seller reads: a ready note goes in it. */
    sellerLocale?: string;
    onUse: (text: string) => void;
};

/**
 * Ready notes to a seller (K-L-04): each in the seller's language, with its meaning in the
 * moderator's own beside it. "Use" puts it in the note, where it can still be changed. Shared by
 * the decisions on an ad, a report and an appeal.
 */
export default function ReadyNotes({ replies, sellerLocale, onUse }: Props) {
    const t = useT();
    const { app } = usePage().props;
    const theirs = languageOf(sellerLocale);
    const mine = languageOf(app.locale);
    const headingId = useId();

    if (replies.length === 0) return null;

    return (
        <section className="space-y-2" aria-labelledby={headingId}>
            <h3 id={headingId} className="text-sm font-medium">
                {t('moderation.decide.replies', { language: t(`content.languages.${theirs}`) })}
            </h3>
            <ul className="max-h-48 space-y-1 overflow-y-auto">
                {replies.map((reply) => (
                    <li key={reply.key} className="flex items-start gap-2 rounded-lg border border-slate-200 p-2 text-sm dark:border-slate-700">
                        <span className="flex-1">
                            <span lang={theirs} className="block">
                                {reply.text[theirs]}
                            </span>
                            {theirs !== mine && (
                                <span lang={mine} className="block text-slate-600 dark:text-slate-400">
                                    {reply.text[mine]}
                                </span>
                            )}
                        </span>
                        <button
                            type="button"
                            onClick={() => onUse(reply.text[theirs])}
                            className="rounded-lg border border-slate-300 px-2 py-1 text-xs font-medium dark:border-slate-600"
                        >
                            {t('moderation.decide.use_reply')}
                        </button>
                    </li>
                ))}
            </ul>
        </section>
    );
}
