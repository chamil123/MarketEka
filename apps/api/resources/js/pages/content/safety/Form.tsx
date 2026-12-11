import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { linkClass } from '@/lib/catalogue';
import { languageFields, languageValues } from '@/lib/content';
import { useT } from '@/lib/useT';

type Notice = Record<string, unknown> & {
    id: number;
    key: string;
    used_by: string;
    updated_at: string | null;
};

type Props = {
    notice: Notice;
    urls: { submit: string; back: string; view: string };
};

/**
 * One topic of the safety advice (K-4-21, ADM-05): its title, the short advice shown on ad pages
 * and in chat, and the checklist "Before you pay", in each language.
 */
export default function SafetyForm({ notice, urls }: Props) {
    const t = useT();
    const form = useForm<Record<string, string | string[]>>({
        ...languageValues<string>(['title', 'short'], notice, ''),
        ...languageValues<string[]>(['checklist'], notice, []),
    });

    const fields: Field[] = languageFields(t, [
        { name: 'title', maxLength: 120 },
        { name: 'short', type: 'textarea', rows: 3, maxLength: 400, help: t('content.safety.short_help') },
        { name: 'checklist', type: 'lines', rows: 8, help: t('content.safety.checklist_help') },
    ]);

    return (
        <>
            <Head title={String(notice.title_en || notice.key)} />
            <Link href={urls.back} className={linkClass}>
                {t('content.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{String(notice.title_en || notice.key)}</h1>
            <p className="text-sm text-slate-600 dark:text-slate-400">
                <span className="font-mono">{notice.key}</span> · {t('content.safety.used_by')}: {notice.used_by}
                {notice.updated_at && ` · ${t('content.updated')}: ${notice.updated_at}`}
                {' · '}
                <a href={urls.view} className={linkClass} target="_blank" rel="noreferrer">
                    {t('content.pages.view')}
                </a>
            </p>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('content.safety.intro')}</p>

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder form={form} fields={fields} submitLabel={t('catalogue.save')} onSubmit={() => form.post(urls.submit, { preserveScroll: true })} />
            </section>
        </>
    );
}
