import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder from '@/kit/FormBuilder';
import { useT } from '@/lib/useT';

type Props = {
    submit: string;
    restart: string;
    /** The QR code as a data: URL of an SVG image. */
    qr: string;
    /** The secret in groups of four, for typing in by hand. */
    secret: string;
};

export default function SetUp({ submit, restart, qr, secret }: Props) {
    const t = useT();
    const form = useForm({ code: '' });

    return (
        <>
            <Head title={t('ui.sign_in.set_up_title')} />
            <h1 className="mb-2 text-xl font-semibold">{t('ui.sign_in.set_up_title')}</h1>
            <p className="mb-4 text-sm text-slate-600 dark:text-slate-400">{t('ui.sign_in.set_up_help')}</p>
            <img src={qr} alt="" width={200} height={200} className="mx-auto mb-3 rounded bg-white p-2" />
            <p className="mb-1 text-sm">{t('ui.sign_in.set_up_manual')}</p>
            <p className="mb-4 font-mono text-sm break-all select-all">{secret}</p>
            <FormBuilder
                form={form}
                fields={[
                    {
                        name: 'code',
                        label: t('ui.sign_in.code'),
                        autoComplete: 'one-time-code',
                        inputMode: 'numeric',
                        required: true,
                        maxLength: 12,
                        help: t('ui.sign_in.never_share'),
                    },
                ]}
                stacked
                submitLabel={t('ui.sign_in.set_up_submit')}
                onSubmit={() => form.post(submit, { onFinish: () => form.reset('code') })}
                footer={
                    <Link href={restart} className="block text-center text-sm underline">
                        {t('ui.sign_in.start_again')}
                    </Link>
                }
            />
        </>
    );
}
