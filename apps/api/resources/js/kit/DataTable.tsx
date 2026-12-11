import { Link, router } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import Icon from '@/kit/Icon';
import { useT } from '@/lib/useT';
import { ariaSort, nextParams, pageWindow, PER_PAGE, rowRange, type TableChange, type TableDefaults, type TablePage, type TableQuery } from '@/lib/table';

export type Column<Row> = {
    key: string;
    label: string;
    /** The sort key the server accepts for this column (TableQuery::fromRequest $sortable). */
    sort?: string;
    render?: (row: Row) => ReactNode;
    className?: string;
};

export type Filter =
    | { key: string; label: string; type: 'select'; options: { value: string; label: string }[]; allLabel?: string }
    | { key: string; label: string; type: 'date' };

type Props<Row> = {
    /** Name of the page prop holding the rows, so only it is reloaded. */
    prop: string;
    page: TablePage<Row>;
    query: TableQuery;
    defaults: TableDefaults;
    columns: Column<Row>[];
    rowKey: (row: Row) => string | number;
    filters?: Filter[];
    searchLabel?: string;
    caption: string;
    /** A row's own page: adds an Actions column with an "Open" button (an eye). */
    rowHref?: (row: Row) => string;
};

const control = 'h-10 rounded-lg border bg-white px-3 text-sm shadow-xs focus:border-brand-600 focus:ring-3 focus:ring-brand-600/20 focus:outline-none dark:bg-slate-900';

/** A row's links read as the row's name (bold, dark), underlined on hover, as in the rest of the kit's lists. */
const cellLinks =
    '[&_a]:font-semibold [&_a]:text-slate-900 [&_a]:no-underline [&_a:hover]:text-brand-700 [&_a:hover]:underline dark:[&_a]:text-slate-100 dark:[&_a:hover]:text-emerald-300';

/**
 * The back office's list (10 §14 kit): search, filters, sorting and paging, all on the server.
 * State lives in the URL, so a filtered list can be bookmarked or shared with a colleague.
 */
export default function DataTable<Row>({ prop, page, query, defaults, columns, rowKey, filters = [], searchLabel, caption, rowHref }: Props<Row>) {
    const t = useT();
    const [search, setSearch] = useState(query.search);
    const first = useRef(true);

    const visit = (change: TableChange) => {
        router.get(window.location.pathname, nextParams(query, page.page, change, defaults), {
            only: [prop, 'query'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    // Search as the person types, a moment after they stop.
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        if (search.trim() === query.search) {
            return;
        }
        const timer = window.setTimeout(() => visit({ search }), 350);
        return () => window.clearTimeout(timer);
    }, [search]);

    const range = rowRange(page);
    const filtered = query.search !== '' || Object.keys(query.filters).length > 0;
    const span = columns.length + (rowHref === undefined ? 0 : 1);

    return (
        <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
            {(searchLabel !== undefined || filters.length > 0) && (
                <div className="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4 dark:border-slate-800">
                    {searchLabel !== undefined && (
                        <label className="relative min-w-60 flex-1">
                            <span className="sr-only">{t('ui.common.search')}</span>
                            <Icon name="search" className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                            <input type="search" value={search} placeholder={searchLabel} onChange={(e) => setSearch(e.target.value)} className={`${control} w-full ps-9`} />
                        </label>
                    )}
                    {filters.map((filter) => (
                        <label key={filter.key} className="relative">
                            <span className="sr-only">{filter.label}</span>
                            {filter.type === 'select' ? (
                                <>
                                    <select
                                        value={query.filters[filter.key] ?? ''}
                                        onChange={(e) => visit({ filter: filter.key, value: e.target.value })}
                                        className={`${control} min-w-44 appearance-none pe-9`}
                                    >
                                        <option value="">{filter.allLabel ?? `${filter.label}: ${t('ui.common.all')}`}</option>
                                        {filter.options.map((option) => (
                                            <option key={option.value} value={option.value}>
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                    <Icon name="chevronDown" className="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-slate-500" />
                                </>
                            ) : (
                                <input
                                    type="date"
                                    title={filter.label}
                                    value={query.filters[filter.key] ?? ''}
                                    onChange={(e) => visit({ filter: filter.key, value: e.target.value })}
                                    className={control}
                                />
                            )}
                        </label>
                    ))}
                    {filtered && (
                        <button
                            type="button"
                            onClick={() => {
                                setSearch('');
                                visit({ clear: true });
                            }}
                            className="inline-flex h-10 items-center gap-1.5 rounded-lg px-3 text-sm font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
                        >
                            <Icon name="x" className="size-4" />
                            {t('ui.common.clear')}
                        </button>
                    )}
                </div>
            )}

            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <caption className="sr-only">{caption}</caption>
                    <thead className="bg-slate-50 text-xs tracking-wide text-slate-500 uppercase dark:bg-slate-800/50 dark:text-slate-400">
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.key}
                                    scope="col"
                                    aria-sort={column.sort === undefined ? undefined : ariaSort(query, defaults, column.sort)}
                                    className={`px-4 py-3 font-semibold whitespace-nowrap ${column.className ?? ''}`}
                                >
                                    {column.sort === undefined ? (
                                        column.label
                                    ) : (
                                        <SortButton
                                            label={column.label}
                                            state={ariaSort(query, defaults, column.sort)}
                                            title={t('ui.table.sort_by', { column: column.label })}
                                            onClick={() => visit({ sort: column.sort as string })}
                                        />
                                    )}
                                </th>
                            ))}
                            {rowHref !== undefined && (
                                <th scope="col" className="px-4 py-3 text-end font-semibold">
                                    {t('ui.table.actions')}
                                </th>
                            )}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                        {page.rows.length === 0 ? (
                            <tr>
                                <td colSpan={span} className="px-4 py-12 text-center text-slate-500">
                                    {t('ui.table.empty')}
                                </td>
                            </tr>
                        ) : (
                            page.rows.map((row) => (
                                <tr key={rowKey(row)} className="hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                                    {columns.map((column) => (
                                        <td key={column.key} className={`px-4 py-3.5 align-middle ${cellLinks} ${column.className ?? ''}`}>
                                            {column.render !== undefined ? column.render(row) : String((row as Record<string, unknown>)[column.key] ?? '')}
                                        </td>
                                    ))}
                                    {rowHref !== undefined && (
                                        <td className="px-4 py-2 text-end">
                                            <Link
                                                href={rowHref(row)}
                                                aria-label={t('ui.table.open')}
                                                title={t('ui.table.open')}
                                                className="inline-flex size-9 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800"
                                            >
                                                <Icon name="eye" className="size-[1.15rem]" />
                                            </Link>
                                        </td>
                                    )}
                                </tr>
                            ))
                        )}
                    </tbody>
                </table>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3 text-sm dark:border-slate-800">
                <div className="flex items-center gap-4 text-slate-600 dark:text-slate-400">
                    <span>{t('ui.table.results', { from: range.from, to: range.to, total: page.total })}</span>
                    <label className="flex items-center gap-2">
                        {t('ui.table.per_page')}
                        <select
                            value={query.per_page}
                            onChange={(e) => visit({ per_page: Number(e.target.value) })}
                            className="h-8 rounded-lg border bg-white px-2 text-slate-900 dark:bg-slate-900 dark:text-slate-100"
                        >
                            {PER_PAGE.map((size) => (
                                <option key={size} value={size}>
                                    {size}
                                </option>
                            ))}
                        </select>
                    </label>
                </div>
                <nav aria-label={t('ui.table.pages')} className="flex items-center gap-1">
                    <PagerButton disabled={page.page <= 1} onClick={() => visit({ page: page.page - 1 })} label={t('ui.table.previous')}>
                        <Icon name="chevronLeft" className="size-4" />
                        <span className="hidden sm:inline">{t('ui.table.prev_short')}</span>
                    </PagerButton>
                    {pageWindow(page.page, Math.max(1, page.last_page)).map((n, i) =>
                        n === null ? (
                            <span key={`gap-${i}`} aria-hidden="true" className="px-1.5 text-slate-400">
                                …
                            </span>
                        ) : (
                            <button
                                key={n}
                                type="button"
                                onClick={() => visit({ page: n })}
                                aria-current={n === page.page ? 'page' : undefined}
                                aria-label={t('ui.table.page', { page: n, pages: page.last_page })}
                                className="hidden h-9 min-w-9 items-center justify-center rounded-lg border border-slate-200 px-2.5 font-medium hover:bg-slate-50 aria-[current=page]:border-slate-900 aria-[current=page]:bg-slate-900 aria-[current=page]:text-white sm:inline-flex dark:border-slate-700 dark:hover:bg-slate-800 dark:aria-[current=page]:border-slate-100 dark:aria-[current=page]:bg-slate-100 dark:aria-[current=page]:text-slate-900"
                            >
                                {n}
                            </button>
                        ),
                    )}
                    <span className="px-2 text-slate-600 sm:hidden dark:text-slate-400">{t('ui.table.page', { page: page.page, pages: page.last_page })}</span>
                    <PagerButton disabled={page.page >= page.last_page} onClick={() => visit({ page: page.page + 1 })} label={t('ui.table.next')}>
                        <span className="hidden sm:inline">{t('ui.table.next_short')}</span>
                        <Icon name="chevronRight" className="size-4" />
                    </PagerButton>
                </nav>
            </div>
        </div>
    );
}

function SortButton({ label, state, title, onClick }: { label: string; state: 'ascending' | 'descending' | 'none'; title: string; onClick: () => void }) {
    return (
        <button type="button" onClick={onClick} title={title} className="inline-flex items-center gap-1 uppercase hover:text-slate-900 dark:hover:text-white">
            {label}
            <Icon name={state === 'ascending' ? 'chevronUp' : state === 'descending' ? 'chevronDown' : 'chevronsUpDown'} className="size-3.5" />
        </button>
    );
}

function PagerButton({ disabled, onClick, label, children }: { disabled: boolean; onClick: () => void; label: string; children: ReactNode }) {
    return (
        <button
            type="button"
            disabled={disabled}
            onClick={onClick}
            aria-label={label}
            className="inline-flex h-9 items-center gap-1 rounded-lg border border-slate-200 px-3 font-medium hover:bg-slate-50 disabled:pointer-events-none disabled:opacity-40 dark:border-slate-700 dark:hover:bg-slate-800"
        >
            {children}
        </button>
    );
}
