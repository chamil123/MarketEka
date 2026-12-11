import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { choices, fieldLabel } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

type Synonym = {
    id: number;
    term: string;
    equivalents: string[];
    scope: string;
    status: string;
};

type Props = {
    /** Null when adding a group. */
    synonym: Synonym | null;
    scopes: string[];
    urls: { submit: string; back: string };
};

/** One group of the search synonym dictionary (K-3-04): its term, its other words, its kind. */
export default function SynonymForm({ synonym, scopes, urls }: Props) {
    const t = useT();
    const form = useForm({
        term: synonym?.term ?? '',
        equivalents: synonym?.equivalents ?? [],
        scope: synonym?.scope ?? 'category',
        status: synonym?.status ?? 'active',
    });

    const title = synonym === null ? t('catalogue.synonyms.new_title') : synonym.term;
    const fields: Field[] = [
        { name: 'term', label: fieldLabel(t, 'term'), help: t('catalogue.synonyms.term_help'), width: 'half', maxLength: 96 },
        { name: 'scope', label: fieldLabel(t, 'scope'), type: 'select', width: 'half', options: choices(t, 'catalogue.synonyms.scopes', scopes) },
        { name: 'equivalents', label: fieldLabel(t, 'equivalents'), type: 'lines', rows: 10, help: t('catalogue.synonyms.equivalents_help') },
        ...(synonym === null
            ? []
            : [
                  {
                      name: 'status',
                      label: fieldLabel(t, 'status'),
                      type: 'select' as const,
                      options: choices(t, 'catalogue.synonyms.statuses', ['active', 'retired']),
                      help: t('catalogue.synonyms.status_help'),
                  },
              ]),
    ];

    return (
        <>
            <Head title={title} />
            <Link href={urls.back} className="text-sm underline">
                {t('catalogue.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{title}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{t('catalogue.synonyms.intro')}</p>

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder
                    form={form}
                    fields={fields}
                    submitLabel={synonym === null ? t('catalogue.create') : t('catalogue.save')}
                    onSubmit={() => form.post(urls.submit, { preserveScroll: true })}
                />
            </section>
        </>
    );
}
