import { Head, Link, usePage } from '@inertiajs/react';
import { useT } from '@/lib/useT';

export default function Error({ status }: { status: 403 | 404 | 500 | 503 }) {
    const { shell_urls: urls } = usePage().props;
    const t = useT();

    return (
        <>
            <Head title={t('ui.errors.title', { status })} />
            <h1 className="text-2xl font-semibold">{t('ui.errors.title', { status })}</h1>
            <p className="text-slate-700 dark:text-slate-300">{t(`ui.errors.${status}`)}</p>
            <Link href={urls.home} className="inline-block underline">
                {t('ui.errors.home')}
            </Link>
        </>
    );
}
