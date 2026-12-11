import { Head, Link, useForm } from '@inertiajs/react';
import FormBuilder from '@/kit/FormBuilder';
import { useT } from '@/lib/useT';

type Props = { submit: string; restart: string };

export default function Code({ submit, restart }: Props) {
    const t = useT();
    const form = useForm({ code: '' });

    return (
        <>
            <Head title={t('ui.sign_in.code_title')} />
            <h1 className="mb-2 text-xl font-semibold">{t('ui.sign_in.code_title')}</h1>
            <p className="mb-4 text-sm text-slate-600 dark:text-slate-400">{t('ui.sign_in.code_help')}</p>
            <FormBuilder
                form={form}
                fields={[
                    {
                        name: 'code',
                        label: t('ui.sign_in.code'),
                        autoComplete: 'one-time-code',
                        inputMode: 'numeric',
                        autoFocus: true,
                        required: true,
                        maxLength: 12,
                        help: t('ui.sign_in.never_share'),
                    },
                ]}
                stacked
                submitLabel={t('ui.sign_in.code_submit')}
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
