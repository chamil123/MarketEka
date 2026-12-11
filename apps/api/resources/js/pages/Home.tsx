import { Head, Link, usePage } from '@inertiajs/react';
import Icon from '@/kit/Icon';
import { navIcon } from '@/lib/navIcons';
import { useT } from '@/lib/useT';

/** The back office's first page: who is signed in, with which roles, and a card for each screen they may use. */
export default function Home() {
    const { staff, nav } = usePage().props;
    const t = useT();
    const screens = nav.flatMap((group) => group.items.filter((item) => item.key !== 'home').map((item) => ({ group: group.key, ...item })));

    return (
        <>
            <Head title={t('ui.nav.home')} />
            <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs dark:border-slate-800 dark:bg-slate-900">
                <h1 className="text-2xl font-semibold">{t('ui.home.title', { name: staff?.name ?? '' })}</h1>
                <p className="mt-1 max-w-prose text-slate-600 dark:text-slate-400">{t('ui.home.intro')}</p>
                <div className="mt-4 flex flex-wrap items-center gap-2">
                    <h2 className="text-sm font-medium text-slate-500">{t('ui.home.roles')}</h2>
                    <ul className="flex flex-wrap gap-2">
                        {(staff?.roles ?? []).map((role) => (
                            <li key={role} className="rounded-md bg-slate-900 px-2.5 py-0.5 text-xs font-semibold text-white dark:bg-slate-100 dark:text-slate-900">
                                {t(`ui.roles.${role}`)}
                            </li>
                        ))}
                    </ul>
                </div>
            </section>

            {screens.length > 0 && (
                <section className="space-y-3">
                    <h2 className="text-base font-semibold">{t('ui.home.shortcuts')}</h2>
                    <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {screens.map((screen) => {
                            const { icon, colour } = navIcon(screen.key);
                            return (
                                <li key={screen.key}>
                                    <Link
                                        href={screen.href}
                                        className="group flex h-full items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs transition hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-md dark:border-slate-800 dark:bg-slate-900 dark:hover:border-slate-700"
                                    >
                                        <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-slate-50 dark:bg-slate-800">
                                            <Icon name={icon} className={`size-5.5 ${colour}`} />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-semibold">{t(`ui.nav.${screen.key}`)}</span>
                                            <span className="block truncate text-xs text-slate-500">{t(`ui.nav.${screen.group}`)}</span>
                                        </span>
                                        <Icon name="chevronRight" className="size-4 text-slate-400 transition-transform group-hover:translate-x-0.5" />
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </section>
            )}
        </>
    );
}
