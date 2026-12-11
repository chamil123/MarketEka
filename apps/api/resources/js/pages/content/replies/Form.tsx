import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { choices, linkClass } from '@/lib/catalogue';
import { languageFields, languageValues } from '@/lib/content';
import { useT } from '@/lib/useT';

type Reply = Record<string, string | number | null> & {
    id: number;
    key: string;
    rule_code: string | null;
    position: number;
    status: string;
    updated_at: string | null;
};

type Props = {
    /** Null when adding a reply. */
    reply: Reply | null;
    rules: { value: string; label: string }[];
    urls: { submit: string; back: string };
};

/**
 * One canned reply (K-L-04): the sentence a moderator can send a seller, in each language, and the
 * rule it is offered with. The key is chosen once, when the reply is added.
 */
export default function CannedReplyForm({ reply, rules, urls }: Props) {
    const t = useT();
    const form = useForm<Record<string, string | number | null>>({
        ...(reply === null ? { key: '' } : { status: reply.status }),
        rule_code: reply?.rule_code ?? null,
        position: reply?.position ?? 50,
        ...languageValues<string>(['text'], reply, ''),
    });

    const title = reply === null ? t('content.replies.new_title') : reply.key;
    const fields: Field[] = [
        ...(reply === null ? [{ name: 'key', label: t('content.replies.key'), width: 'half' as const, maxLength: 40, autoComplete: 'off', help: t('content.replies.key_help') }] : []),
        { name: 'rule_code', label: t('content.replies.rule'), type: 'select', width: 'half', empty: t('content.replies.any_rule'), options: rules, help: t('content.replies.rule_help') },
        { name: 'position', label: t('content.pages.position'), type: 'number', width: 'half', inputMode: 'numeric' },
        ...languageFields(t, [{ name: 'text', type: 'textarea', rows: 3, maxLength: 500, help: t('content.replies.text_help') }]),
        ...(reply === null
            ? []
            : [{ name: 'status', label: t('content.status'), type: 'select' as const, options: choices(t, 'content.statuses', ['active', 'retired']), help: t('content.replies.status_help') }]),
    ];

    return (
        <>
            <Head title={title} />
            <Link href={urls.back} className={linkClass}>
                {t('content.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{title}</h1>
            {reply?.updated_at && (
                <p className="text-sm text-slate-600 dark:text-slate-400">
                    {t('content.updated')}: {reply.updated_at}
                </p>
            )}
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('content.replies.intro')}</p>

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder
                    form={form}
                    fields={fields}
                    submitLabel={reply === null ? t('catalogue.create') : t('catalogue.save')}
                    onSubmit={() => form.post(urls.submit, { preserveScroll: true })}
                />
            </section>
        </>
    );
}
