import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder, { type Field } from '@/kit/FormBuilder';
import { linkClass } from '@/lib/catalogue';
import { useT } from '@/lib/useT';
import type { Kind } from './Index';

type Values = {
    kind: Kind | null;
    authority: string;
    reference: string;
    received_via: string | null;
    received_at: string;
    scope: string;
    members: string;
    ads: string;
    conversations: string;
    hold_until: string;
};

type Props = {
    kinds: Kind[];
    channels: string[];
    hold_default: string;
    today: string;
    urls: { store: string; list: string };
};

/**
 * Entering a request from the police, a court or another authority (K-4-20), as it came: who, their
 * reference, how and when, what it asks as written, and what it names by id. Everything it names is
 * held from now until the date chosen (a default is filled in).
 */
export default function NewLegalRequest({ kinds, channels, hold_default, today, urls }: Props) {
    const t = useT();
    const form = useForm<Values>({
        kind: null,
        authority: '',
        reference: '',
        received_via: null,
        received_at: today,
        scope: '',
        members: '',
        ads: '',
        conversations: '',
        hold_until: hold_default,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const label = (name: string) => t(`legal_requests.form.${name}`);

    const fields: Field[] = [
        { name: 'kind', label: label('kind'), type: 'select', width: 'half', empty: '—', options: kinds.map((kind) => ({ value: kind, label: t(`legal_requests.kinds.${kind}`) })) },
        { name: 'received_via', label: label('received_via'), type: 'select', width: 'half', empty: '—', options: channels.map((channel) => ({ value: channel, label: t(`legal_requests.channels.${channel}`) })) },
        { name: 'authority', label: label('authority'), width: 'half', maxLength: 200 },
        { name: 'reference', label: label('reference'), width: 'half', maxLength: 100 },
        { name: 'received_at', label: label('received_at'), type: 'date', width: 'half', max: today },
        { name: 'scope', label: label('scope'), type: 'textarea', rows: 6, maxLength: 5000 },
        { name: 'members', label: label('members'), type: 'textarea', rows: 3, width: 'third' },
        { name: 'ads', label: label('ads'), type: 'textarea', rows: 3, width: 'third' },
        { name: 'conversations', label: label('conversations'), type: 'textarea', rows: 3, width: 'third' },
        { name: 'hold_until', label: label('hold_until'), type: 'date', width: 'half', min: today, help: label('hold_help') },
    ];

    return (
        <>
            <Head title={label('title')} />
            <Link href={urls.list} className={linkClass}>
                {t('legal_requests.back')}
            </Link>
            <h1 className="text-2xl font-semibold">{label('title')}</h1>
            <p className="max-w-3xl text-sm text-slate-600 dark:text-slate-400">{label('help')}</p>

            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                {errors.targets && (
                    <p role="alert" className="mb-4 text-sm text-red-700 dark:text-red-400">
                        {errors.targets}
                    </p>
                )}
                <FormBuilder form={form} fields={fields} submitLabel={label('submit')} onSubmit={() => form.post(urls.store, { preserveScroll: true })} />
            </section>
        </>
    );
}
