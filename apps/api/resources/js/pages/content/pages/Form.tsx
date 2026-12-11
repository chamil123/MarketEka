import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { choices, linkClass } from '@/lib/catalogue';
import { languageFields, languageValues } from '@/lib/content';
import { useT } from '@/lib/useT';

type Page = Record<string, string | number | null> & {
    id: number;
    key: string;
    group: string;
    position: number;
    status: string;
    updated_at: string | null;
    /** Its title in the staff member's language. */
    title: string;
};

type Props = {
    /** Null when adding a help page. */
    page: Page | null;
    urls: { submit: string; back: string; view: string | null };
};

const TEXTS = ['title', 'summary', 'body'];

/**
 * A help page or the about page (K-4-21, ADM-05): its title, summary and body in each language.
 * The address is chosen once, when the page is added. Every save is in the audit log.
 */
export default function PageForm({ page, urls }: Props) {
    const t = useT();
    const form = useForm<Record<string, string | number>>({
        ...(page === null ? { key: '' } : { status: page.status }),
        position: page?.position ?? 50,
        ...languageValues<string>(TEXTS, page, ''),
    });

    const title = page === null ? t('content.pages.new_title') : String(page.title);
    const fields: Field[] = [
        ...(page === null
            ? [{ name: 'key', label: t('content.pages.key'), width: 'half' as const, maxLength: 40, autoComplete: 'off', help: t('content.pages.key_help') }]
            : []),
        { name: 'position', label: t('content.pages.position'), type: 'number', width: 'half', inputMode: 'numeric', help: t('content.pages.position_help') },
        ...languageFields(t, [
            { name: 'title', width: 'half', maxLength: 160 },
            { name: 'summary', width: 'half', maxLength: 300, help: t('content.pages.summary_help') },
            { name: 'body', type: 'textarea', rows: 14, maxLength: 20000, help: t('content.pages.body_help') },
        ]),
        ...(page === null
            ? []
            : [
                  {
                      name: 'status',
                      label: t('content.status'),
                      type: 'select' as const,
                      options: choices(t, 'content.statuses', ['active', 'retired']),
                      help: t('content.pages.status_help'),
                  },
              ]),
    ];

    return (
        <>
            <Head title={title} />
            <Link href={urls.back} className={linkClass}>
                {t('content.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{title}</h1>
            {page !== null && (
                <p className="text-sm text-slate-600 dark:text-slate-400">
                    <span className="font-mono">{page.key}</span> · {t(`content.pages.groups.${page.group}`)}
                    {page.updated_at && ` · ${t('content.updated')}: ${page.updated_at}`}
                    {urls.view && (
                        <>
                            {' · '}
                            <a href={urls.view} className={linkClass} target="_blank" rel="noreferrer">
                                {t('content.pages.view')}
                            </a>
                        </>
                    )}
                </p>
            )}
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('content.pages.intro')}</p>

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder
                    form={form}
                    fields={fields}
                    submitLabel={page === null ? t('catalogue.create') : t('catalogue.save')}
                    onSubmit={() => form.post(urls.submit, { preserveScroll: true })}
                />
            </section>
        </>
    );
}
