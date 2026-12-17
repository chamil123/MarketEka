import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import Flash from '@/kit/Flash';
import Icon from '@/kit/Icon';
import LanguageSwitch from '@/kit/LanguageSwitch';
import { navIcon } from '@/lib/navIcons';
import { useT } from '@/lib/useT';
import type { NavGroup } from '@/types/inertia';

const SIDEBAR_KEY = 'marketeka.staff.sidebar';
const CLOSED_KEY = 'marketeka.staff.nav.closed';

/** Reads a remembered choice; a blocked or empty storage gives the default. */
function remembered<T>(key: string, fallback: T): T {
    try {
        const value = window.localStorage.getItem(key);
        return value === null ? fallback : (JSON.parse(value) as T);
    } catch {
        return fallback;
    }
}

function remember(key: string, value: unknown): void {
    try {
        window.localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Not remembered: the menu still works.
    }
}

/**
 * The signed-in back office: a menu by permission (groups that fold, each entry with its icon),
 * the page's place in it, language, a link to the website, the staff member's own menu with
 * sign-out, and one-off messages. On a wide screen the menu runs down the page's left edge and can
 * be hidden; on a phone it opens over the page.
 */
export default function AppLayout({ children }: { children: ReactNode }) {
    const { staff, nav, shell_urls: urls } = usePage().props;
    const url = usePage().url;
    const t = useT();
    const [drawer, setDrawer] = useState(false);
    const [hidden, setHidden] = useState(false);
    const [closed, setClosed] = useState<string[]>([]);

    useEffect(() => {
        setHidden(remembered(SIDEBAR_KEY, false));
        setClosed(remembered<string[]>(CLOSED_KEY, []));
    }, []);
    // A new page closes the phone's menu.
    useEffect(() => setDrawer(false), [url]);

    const path = url.split('?')[0] ?? url;
    const isActive = (href: string) => (href === urls.home ? path === href : path === href || path.startsWith(`${href}/`));
    const current = nav.flatMap((group) => group.items.map((item) => ({ group, item }))).find(({ item }) => isActive(item.href));

    const toggleMenu = () => {
        if (window.matchMedia('(min-width: 64rem)').matches) {
            setHidden((value) => {
                remember(SIDEBAR_KEY, !value);
                return !value;
            });
        } else {
            setDrawer((open) => !open);
        }
    };
    const toggleGroup = (key: string) =>
        setClosed((keys) => {
            const next = keys.includes(key) ? keys.filter((k) => k !== key) : [...keys, key];
            remember(CLOSED_KEY, next);
            return next;
        });

    const panel = (
        <div className="flex h-full flex-col border-e border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <Link href={urls.home} className="flex h-14 shrink-0 items-center gap-2.5 border-b border-slate-100 px-5 dark:border-slate-800">
                <span aria-hidden="true" className="flex size-8 items-center justify-center rounded-lg bg-brand-600 text-sm font-bold text-white">
                    M
                </span>
                <span className="font-semibold">{t('ui.app_title')}</span>
            </Link>
            <nav id="staff-menu" aria-label={t('ui.common.menu')} className="flex-1 space-y-1 overflow-y-auto px-3 pt-1 pb-3">
                {nav.map((group) => (
                    <MenuGroup key={group.key} group={group} open={!closed.includes(group.key) || current?.group.key === group.key} onToggle={() => toggleGroup(group.key)} isActive={isActive} />
                ))}
            </nav>
            {staff !== null && <AccountMenu name={staff.name} email={staff.email} signOut={urls.sign_out} />}
        </div>
    );

    return (
        <div className="min-h-screen bg-slate-100/70 lg:flex dark:bg-slate-950">
            <a href="#content" className="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded focus:bg-white focus:p-2">
                {t('ui.common.skip_to_content')}
            </a>

            {/* Wide screens: the menu along the page's left edge, which the top bar's button hides. */}
            <aside className={`${hidden ? 'lg:hidden' : 'lg:block'} sticky top-0 hidden h-screen w-64 shrink-0`}>{panel}</aside>

            {/* Phones and tablets: the same menu over the page. */}
            {drawer && (
                <div className="fixed inset-0 z-40 lg:hidden">
                    <button type="button" aria-label={t('ui.common.close')} className="absolute inset-0 bg-slate-900/40" onClick={() => setDrawer(false)} />
                    <aside className="relative h-full w-72 max-w-[85vw] shadow-xl">{panel}</aside>
                </div>
            )}

            <div className="flex min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur lg:px-6 dark:border-slate-800 dark:bg-slate-900/90">
                    <button
                        type="button"
                        onClick={toggleMenu}
                        aria-controls="staff-menu"
                        aria-label={t('ui.common.toggle_menu')}
                        title={t('ui.common.toggle_menu')}
                        className="rounded-lg p-1.5 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        <Icon name="panelLeft" />
                    </button>
                    {current !== undefined && (
                        <p className="flex min-w-0 items-center gap-1.5 text-sm">
                            <span className="hidden text-slate-500 sm:inline">{t(`ui.nav.${current.group.key}`)}</span>
                            <Icon name="chevronRight" className="hidden size-4 text-slate-400 sm:block" />
                            <span className="truncate font-medium">{t(`ui.nav.${current.item.key}`)}</span>
                        </p>
                    )}
                    <div className="ms-auto flex items-center gap-2">
                        <LanguageSwitch />
                        {urls.website && (
                            <a
                                href={urls.website}
                                target="_blank"
                                rel="noopener"
                                className="hidden items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100 sm:inline-flex dark:text-slate-200 dark:hover:bg-slate-800"
                            >
                                <Icon name="externalLink" className="size-4" />
                                {t('ui.common.website')}
                            </a>
                        )}
                    </div>
                </header>

                {/* The page fills the width beside the menu, as tables need; intro texts keep their own reading width (max-w-3xl). */}
                <main id="content" className="w-full min-w-0 flex-1 space-y-5 p-4 lg:p-6">
                    <Flash />
                    {children}
                </main>
            </div>
        </div>
    );
}

function MenuGroup({ group, open, onToggle, isActive }: { group: NavGroup; open: boolean; onToggle: () => void; isActive: (href: string) => boolean }) {
    const t = useT();
    const id = `nav-${group.key}`;

    return (
        <div className="pt-2">
            <button
                type="button"
                onClick={onToggle}
                aria-expanded={open}
                aria-controls={id}
                className="flex w-full items-center justify-between rounded-md px-2 py-1 text-xs font-semibold tracking-wide text-slate-500 uppercase hover:text-slate-700 dark:hover:text-slate-300"
            >
                {t(`ui.nav.${group.key}`)}
                <Icon name={open ? 'chevronDown' : 'chevronRight'} className="size-3.5" />
            </button>
            <ul id={id} hidden={!open} className="mt-0.5 space-y-0.5">
                {group.items.map((item) => {
                    const { icon, colour } = navIcon(item.key);
                    return (
                        <li key={item.key}>
                            <Link
                                href={item.href}
                                aria-current={isActive(item.href) ? 'page' : undefined}
                                className="flex items-center gap-3 rounded-lg px-2.5 py-2 text-sm text-slate-700 hover:bg-slate-100 aria-[current=page]:bg-slate-100 aria-[current=page]:font-semibold aria-[current=page]:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:aria-[current=page]:bg-slate-800 dark:aria-[current=page]:text-white"
                            >
                                <Icon name={icon} className={`size-[1.15rem] ${colour}`} />
                                {t(`ui.nav.${item.key}`)}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

/** The staff member at the foot of the menu, with a small menu holding sign-out. */
function AccountMenu({ name, email, signOut }: { name: string; email: string; signOut: string }) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const box = useRef<HTMLDivElement>(null);
    const initials = name
        .split(/\s+/)
        .filter((part) => part !== '')
        .slice(0, 2)
        .map((part) => part.charAt(0).toLocaleUpperCase())
        .join('');

    useEffect(() => {
        if (!open) {
            return;
        }
        const close = (event: MouseEvent | KeyboardEvent) => {
            if (event instanceof KeyboardEvent ? event.key === 'Escape' : !box.current?.contains(event.target as Node)) {
                setOpen(false);
            }
        };
        document.addEventListener('mousedown', close);
        document.addEventListener('keydown', close);
        return () => {
            document.removeEventListener('mousedown', close);
            document.removeEventListener('keydown', close);
        };
    }, [open]);

    return (
        <div ref={box} className="relative border-t border-slate-100 p-3 dark:border-slate-800">
            {open && (
                <div className="absolute inset-x-3 bottom-full mb-1 rounded-xl border border-slate-200 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-900">
                    <button
                        type="button"
                        onClick={() => router.post(signOut)}
                        className="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950"
                    >
                        <Icon name="logOut" className="size-4" />
                        {t('ui.common.sign_out')}
                    </button>
                </div>
            )}
            <button
                type="button"
                onClick={() => setOpen((value) => !value)}
                aria-expanded={open}
                aria-label={t('ui.common.account_menu')}
                className="flex w-full items-center gap-3 rounded-lg p-1.5 text-start hover:bg-slate-100 dark:hover:bg-slate-800"
            >
                <span aria-hidden="true" className="flex size-9 shrink-0 items-center justify-center rounded-full bg-slate-100 text-sm font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                    {initials}
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-semibold">{name}</span>
                    <span className="block truncate text-xs text-slate-500">{email}</span>
                </span>
                <Icon name="chevronsUpDown" className="size-4 text-slate-400" />
            </button>
        </div>
    );
}
