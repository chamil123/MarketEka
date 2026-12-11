import type { ReactNode } from 'react';
import Flash from '@/kit/Flash';
import LanguageSwitch from '@/kit/LanguageSwitch';
import { useT } from '@/lib/useT';

/** The sign-in pages: a narrow card, the language switch, and nothing else. */
export default function AuthLayout({ children }: { children: ReactNode }) {
    const t = useT();

    return (
        <div className="flex min-h-screen flex-col items-center justify-center gap-5 bg-slate-100/70 p-4 dark:bg-slate-950">
            <div className="flex w-full max-w-sm items-center justify-between">
                <span className="flex items-center gap-2.5 font-semibold">
                    <span aria-hidden="true" className="flex size-8 items-center justify-center rounded-lg bg-brand-600 text-sm font-bold text-white">
                        M
                    </span>
                    {t('ui.app_title')}
                </span>
                <LanguageSwitch />
            </div>
            <main className="w-full max-w-sm space-y-4 rounded-2xl border border-slate-200 bg-white p-7 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <Flash />
                {children}
            </main>
        </div>
    );
}
