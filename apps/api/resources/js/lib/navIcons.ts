import type { IconName } from '@/kit/Icon';

/**
 * Each menu entry's icon and its colour (App\Modules\BackOffice\Http\Navigation's keys). The colour
 * only tells the entries apart at a glance; the words beside them say what they are.
 */
export const NAV_ICONS: Record<string, { icon: IconName; colour: string }> = {
    home: { icon: 'home', colour: 'text-sky-600 dark:text-sky-400' },
    health: { icon: 'activity', colour: 'text-rose-600 dark:text-rose-400' },
    moderation_queue: { icon: 'inbox', colour: 'text-violet-600 dark:text-violet-400' },
    moderation_appeals: { icon: 'scale', colour: 'text-amber-600 dark:text-amber-400' },
    moderation_checks: { icon: 'shieldCheck', colour: 'text-emerald-600 dark:text-emerald-400' },
    moderation_reports: { icon: 'flag', colour: 'text-red-600 dark:text-red-400' },
    moderation_reviews: { icon: 'message', colour: 'text-yellow-600 dark:text-yellow-400' },
    members: { icon: 'users', colour: 'text-blue-600 dark:text-blue-400' },
    businesses: { icon: 'building', colour: 'text-amber-600 dark:text-amber-400' },
    identity_checks: { icon: 'idBadge', colour: 'text-cyan-600 dark:text-cyan-400' },
    orders: { icon: 'receipt', colour: 'text-emerald-600 dark:text-emerald-400' },
    prices: { icon: 'tag', colour: 'text-fuchsia-600 dark:text-fuchsia-400' },
    data_requests: { icon: 'fileDown', colour: 'text-teal-600 dark:text-teal-400' },
    legal_requests: { icon: 'landmark', colour: 'text-indigo-600 dark:text-indigo-400' },
    categories: { icon: 'layers', colour: 'text-teal-600 dark:text-teal-400' },
    attributes: { icon: 'sliders', colour: 'text-orange-600 dark:text-orange-400' },
    places: { icon: 'mapPin', colour: 'text-pink-600 dark:text-pink-400' },
    synonyms: { icon: 'languages', colour: 'text-cyan-600 dark:text-cyan-400' },
    legal: { icon: 'fileText', colour: 'text-indigo-600 dark:text-indigo-400' },
    pages: { icon: 'bookOpen', colour: 'text-green-600 dark:text-green-400' },
    safety_notices: { icon: 'shield', colour: 'text-emerald-600 dark:text-emerald-400' },
    rule_texts: { icon: 'list', colour: 'text-amber-600 dark:text-amber-400' },
    canned_replies: { icon: 'message', colour: 'text-sky-600 dark:text-sky-400' },
    accounts: { icon: 'idBadge', colour: 'text-violet-600 dark:text-violet-400' },
    settings: { icon: 'gear', colour: 'text-slate-600 dark:text-slate-300' },
    flags: { icon: 'toggle', colour: 'text-lime-600 dark:text-lime-400' },
    audit: { icon: 'history', colour: 'text-orange-600 dark:text-orange-400' },
};

/** The entry's icon, or a plain dot for an entry added without one. */
export function navIcon(key: string): { icon: IconName; colour: string } {
    return NAV_ICONS[key] ?? { icon: 'list', colour: 'text-slate-500' };
}
