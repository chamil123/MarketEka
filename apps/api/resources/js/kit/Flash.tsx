import { usePage } from '@inertiajs/react';
import Icon from '@/kit/Icon';

/** A one-off message after a redirect (`status` flashed by the server, already translated). */
export default function Flash() {
    const { flash } = usePage().props;
    if (flash.status === null) {
        return null;
    }

    return (
        <p
            role="status"
            className={`flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm shadow-xs ${
                flash.status.tone === 'success'
                    ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200'
                    : 'border-red-200 bg-red-50 text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200'
            }`}
        >
            <Icon name={flash.status.tone === 'success' ? 'check' : 'alert'} className="mt-0.5 size-4" />
            {flash.status.message}
        </p>
    );
}
