import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { linkClass } from '@/lib/catalogue';
import { useT } from '@/lib/useT';

type Values = Record<string, string>;

type Props = {
    /** Null while creating a new version. */
    document: { id: number; version: number; status: 'draft' | 'published'; published_at: string | null; acceptances: string } | null;
    kind: string;
    values: Values;
    version: number;
    urls: { submit: string; back: string; publish?: string };
};

const LOCALES = ['en', 'si', 'ta'] as const;

/**
 * One version of the terms of use or the privacy notice (K-1-13). A draft is a form; a published
 * version is shown as it is and cannot change. Publishing asks for a reason (audit log).
 */
export default function LegalForm({ document, kind, values, version, urls }: Props) {
    const t = useT();
    const form = useForm<Values>(values);
    const [publishing, setPublishing] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const kindName = t(`legal.kinds.${kind}`);
    const title = document === null ? t('legal.new_title', { kind: kindName }) : t('legal.version_title', { kind: kindName, version });
    const published = document?.status === 'published';
    const label = (name: string) => t(`legal_fields.${name}`);

    const fields: Field[] = [
        ...LOCALES.map((l): Field => ({ name: `title_${l}`, label: label(`title_${l}`), width: 'third', lang: l, maxLength: 160 })),
        ...LOCALES.map((l): Field => ({ name: `body_${l}`, label: label(`body_${l}`), type: 'textarea', rows: 18, lang: l, help: t('legal.body_help') })),
        ...LOCALES.map((l): Field => ({ name: `summary_${l}`, label: label(`summary_${l}`), type: 'textarea', rows: 4, lang: l, maxLength: 1000, help: t('legal.summary_help') })),
    ];

    const publish = (reason: string) => {
        if (!urls.publish) return;
        router.post(
            urls.publish,
            { reason },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setPublishing(false),
                onError: (errors) => setError(Object.values(errors)[0]),
            },
        );
    };

    return (
        <>
            <Head title={title} />
            <Link href={urls.back} className="text-sm underline">
                {t('legal.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{title}</h1>

            {document !== null && (
                <p className="text-sm text-slate-600 dark:text-slate-400">
                    {published ? t('legal.read_only', { date: document.published_at ?? '' }) : t('legal.draft_note')} {document.acceptances}
                </p>
            )}

            {published ? (
                <div className="grid gap-4 lg:grid-cols-3">
                    {LOCALES.map((l) => (
                        <article key={l} lang={l} className="space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-lg font-semibold">{values[`title_${l}`]}</h2>
                            {values[`summary_${l}`] && <p className="rounded-lg bg-amber-50 p-2 text-sm dark:bg-amber-950">{values[`summary_${l}`]}</p>}
                            <div className="text-sm whitespace-pre-wrap">{values[`body_${l}`]}</div>
                        </article>
                    ))}
                </div>
            ) : (
                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <FormBuilder
                        form={form}
                        fields={fields}
                        submitLabel={document === null ? t('legal.create') : t('legal.save')}
                        onSubmit={() => form.post(urls.submit, { preserveScroll: true })}
                    />
                </section>
            )}

            {document !== null && !published && urls.publish && (
                <div>
                    <button
                        type="button"
                        disabled={form.isDirty}
                        onClick={() => {
                            setError(undefined);
                            setPublishing(true);
                        }}
                        className="rounded-lg bg-brand-600 px-4 py-2 font-medium text-white hover:bg-brand-700 disabled:opacity-50"
                    >
                        {t('legal.publish')}
                    </button>
                </div>
            )}

            <ConfirmDialog
                open={publishing}
                title={t('legal.publish_title', { kind: kindName, version })}
                message={t('legal.publish_message')}
                confirmLabel={t('legal.publish')}
                requireReason
                processing={processing}
                error={error}
                onConfirm={publish}
                onCancel={() => setPublishing(false)}
            />

            {document !== null && published && (
                <p>
                    <Link href={urls.back} className={linkClass}>
                        {t('legal.back')}
                    </Link>
                </p>
            )}
        </>
    );
}
