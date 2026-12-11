import { Head, useForm } from '@inertiajs/react';
import FormBuilder from '@/kit/FormBuilder';
import { useT } from '@/lib/useT';

type Props = {
    submit: string;
    /** Why the last session ended, if not by choice. */
    signedOut: 'idle' | 'suspended' | null;
};

export default function SignIn({ submit, signedOut }: Props) {
    const t = useT();
    const form = useForm({ email: '', password: '' });

    return (
        <>
            <Head title={t('ui.sign_in.title')} />
            <h1 className="mb-4 text-xl font-semibold">{t('ui.sign_in.title')}</h1>
            {signedOut !== null && (
                <p role="status" className="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                    {t(`ui.sign_in.signed_out.${signedOut}`)}
                </p>
            )}
            <FormBuilder
                form={form}
                fields={[
                    { name: 'email', label: t('ui.sign_in.email'), type: 'email', autoComplete: 'username', autoFocus: true, required: true, maxLength: 190 },
                    { name: 'password', label: t('ui.sign_in.password'), type: 'password', autoComplete: 'current-password', required: true },
                ]}
                stacked
                submitLabel={t('ui.sign_in.submit')}
                onSubmit={() => form.post(submit, { onFinish: () => form.reset('password') })}
            />
        </>
    );
}
