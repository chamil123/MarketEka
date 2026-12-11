import { router, usePage } from '@inertiajs/react';
import Icon from '@/kit/Icon';
import { useT } from '@/lib/useT';

/** Switches the back office between English, Sinhala and Tamil; each name in its own script. */
export default function LanguageSwitch() {
    const { app, shell_urls: urls } = usePage().props;
    const t = useT();

    return (
        <label className="relative flex items-center text-sm">
            <span className="sr-only">{t('ui.common.language')}</span>
            <Icon name="globe" className="pointer-events-none absolute start-2.5 size-4 text-slate-500" />
            <select
                value={app.locale}
                onChange={(e) => router.post(urls.locale, { locale: e.target.value }, { preserveScroll: true })}
                className="h-9 appearance-none rounded-lg border bg-white ps-8 pe-8 font-medium shadow-xs dark:bg-slate-900"
            >
                {app.locales.map((locale) => (
                    <option key={locale.code} value={locale.code} lang={locale.code}>
                        {locale.name}
                    </option>
                ))}
            </select>
            <Icon name="chevronDown" className="pointer-events-none absolute end-2.5 size-4 text-slate-500" />
        </label>
    );
}
