import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';
import { translate, type Dictionary, type Params } from './i18n';

/**
 * `t('ui.nav.home')`, `t('audit.actions.staff.signed_in')`: text in the page's language.
 * Never write user-facing English in a component; add the key to the lang files (en, si, ta).
 */
export function useT(): (key: string, params?: Params) => string {
    const { t } = usePage().props;

    return useCallback((key: string, params?: Params) => translate(t as unknown as Dictionary, key, params), [t]);
}
