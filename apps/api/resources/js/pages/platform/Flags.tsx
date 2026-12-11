import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import ConfirmDialog from '@/kit/ConfirmDialog';
import { useT } from '@/lib/useT';

type Flag = {
    key: string;
    enabled: boolean;
    default: boolean;
    public: boolean;
    changed_at: string | null;
    changed_by: string | null;
    url: string;
};

/** Feature flags (K-1-23): switches that take effect at once; each change needs a reason. */
export default function Flags({ flags }: { flags: Flag[] }) {
    const t = useT();
    const [switching, setSwitching] = useState<Flag | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | undefined>();

    const label = (flag: Flag) => t(`features.${flag.key}.label`);

    const confirm = (reason: string) => {
        if (switching === null) return;
        router.post(
            switching.url,
            { enabled: !switching.enabled, reason },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setSwitching(null),
                onError: (errors) => setError(errors.reason ?? errors.enabled),
            },
        );
    };

    return (
        <>
            <Head title={t('ui.platform.flags_title')} />
            <h1 className="text-2xl font-semibold">{t('ui.platform.flags_title')}</h1>
            <p className="max-w-prose text-sm text-slate-600 dark:text-slate-400">{t('ui.platform.flags_help')}</p>

            <ul className="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white dark:divide-slate-800 dark:border-slate-800 dark:bg-slate-900">
                {flags.map((flag) => (
                    <li key={flag.key} className="flex flex-wrap items-start justify-between gap-3 p-4">
                        <div className="min-w-0 flex-1 space-y-1">
                            <p className="font-medium">
                                {label(flag)}{' '}
                                <span
                                    className={`ms-1 rounded-full px-2 py-0.5 text-xs ${
                                        flag.enabled ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950 dark:text-emerald-200' : 'bg-red-100 text-red-900 dark:bg-red-950 dark:text-red-200'
                                    }`}
                                >
                                    {flag.enabled ? t('ui.platform.on') : t('ui.platform.off')}
                                </span>
                            </p>
                            <p className="text-sm text-slate-600 dark:text-slate-400">{t(`features.${flag.key}.help`)}</p>
                            <p className="text-xs text-slate-500">
                                <span className="font-mono">{flag.key}</span> · {t('ui.platform.default', { state: flag.default ? t('ui.platform.on') : t('ui.platform.off') })}
                                {flag.public && ` · ${t('ui.platform.public')}`}
                                {flag.changed_at !== null && ` · ${t('ui.platform.changed', { when: flag.changed_at, name: flag.changed_by ?? '?' })}`}
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => {
                                setError(undefined);
                                setSwitching(flag);
                            }}
                            className={`rounded-md border px-3 py-1.5 text-sm ${
                                flag.enabled
                                    ? 'border-red-300 text-red-800 hover:bg-red-50 dark:border-red-800 dark:text-red-300 dark:hover:bg-red-950'
                                    : 'border-slate-300 hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800'
                            }`}
                        >
                            {flag.enabled ? t('ui.platform.turn_off') : t('ui.platform.turn_on')}
                        </button>
                    </li>
                ))}
            </ul>

            <ConfirmDialog
                open={switching !== null}
                title={switching === null ? '' : t(switching.enabled ? 'ui.platform.confirm_off' : 'ui.platform.confirm_on', { flag: label(switching) })}
                message={t('ui.platform.confirm_message')}
                confirmLabel={switching?.enabled ? t('ui.platform.turn_off') : t('ui.platform.turn_on')}
                tone={switching?.enabled ? 'danger' : 'default'}
                requireReason
                processing={processing}
                error={error}
                onConfirm={confirm}
                onCancel={() => setSwitching(null)}
            />
        </>
    );
}
