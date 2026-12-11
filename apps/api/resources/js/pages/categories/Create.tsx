import { Head, Link, useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import FormBuilder from '@/kit/FormBuilder';
import { fieldLabel } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

type Props = {
    parents: { id: number; key: string; name: string }[];
    categories: { id: number; name: string; depth: number }[];
    urls: { submit: string; back: string };
};

export default function CategoryCreate({ parents, categories, urls }: Props) {
    const t = useT();
    const form = useForm({ parent_id: null as string | null, key: '', slug: '', name_en: '', name_si: '', name_ta: '', copy_fields_from: null as string | null });

    // Suggest the web address from the key, until someone types a different one.
    const suggested = useRef('');
    useEffect(() => {
        const next = form.data.key.replaceAll('_', '-');
        if (form.data.slug === '' || form.data.slug === suggested.current) {
            form.setData('slug', next);
        }
        suggested.current = next;
    }, [form.data.key]);

    return (
        <>
            <Head title={t('catalogue.categories.new')} />
            <Link href={urls.back} className="text-sm underline">
                {t('catalogue.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{t('catalogue.categories.new')}</h1>
            <p className="max-w-prose text-sm text-slate-600 dark:text-slate-400">{t('catalogue.categories.new_help')}</p>

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <FormBuilder
                    form={form}
                    fields={[
                        {
                            name: 'parent_id',
                            label: fieldLabel(t, 'parent_id'),
                            type: 'select',
                            empty: t('catalogue.categories.parent_none'),
                            options: parents.map((p) => ({ value: String(p.id), label: p.name })),
                        },
                        { name: 'key', label: fieldLabel(t, 'key'), width: 'half', help: `${t('catalogue.categories.key_help')} ${t('catalogue.unchangeable')}.`, maxLength: 40 },
                        { name: 'slug', label: fieldLabel(t, 'slug'), width: 'half', help: `${t('catalogue.categories.slug_help')} ${t('catalogue.unchangeable')}.`, maxLength: 64 },
                        { name: 'name_en', label: fieldLabel(t, 'name_en'), width: 'third', lang: 'en', maxLength: 96 },
                        { name: 'name_si', label: fieldLabel(t, 'name_si'), width: 'third', lang: 'si', maxLength: 96 },
                        { name: 'name_ta', label: fieldLabel(t, 'name_ta'), width: 'third', lang: 'ta', maxLength: 96 },
                        {
                            name: 'copy_fields_from',
                            label: fieldLabel(t, 'copy_fields_from'),
                            type: 'select',
                            empty: t('catalogue.categories.copy_none'),
                            options: categories.map((c) => ({ value: String(c.id), label: `${c.depth > 0 ? '— ' : ''}${c.name}` })),
                        },
                    ]}
                    submitLabel={t('catalogue.create')}
                    onSubmit={() => form.post(urls.submit)}
                />
            </section>
        </>
    );
}
