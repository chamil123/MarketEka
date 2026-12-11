/**
 * The state of a back-office list, as the server reads it (App\Shared\Table\TableQuery):
 *
 *     ?search=nimal&filter[status]=active&sort=name&direction=desc&page=2&per_page=50
 *
 * Pure functions, so they are unit-tested (table.test.ts); kit/DataTable.tsx uses them.
 */
export type Direction = 'asc' | 'desc';

export type TableQuery = {
    search: string;
    filters: Record<string, string>;
    sort: string | null;
    direction: Direction;
    per_page: number;
};

export type TablePage<Row> = {
    rows: Row[];
    total: number;
    page: number;
    per_page: number;
    last_page: number;
};

export type TableDefaults = { sort: string | null; direction: Direction };

export type TableChange =
    | { search: string }
    | { filter: string; value: string | null }
    | { sort: string }
    | { page: number }
    | { per_page: number }
    | { clear: true };

export const PER_PAGE = [25, 50, 100] as const;

export type TableParams = {
    search?: string;
    filter?: Record<string, string>;
    sort?: string;
    direction?: Direction;
    page?: number;
    per_page?: number;
};

/**
 * The query-string parameters after a change. Any change but a page change goes back to page 1.
 * Values equal to the defaults are left out, so links stay short and readable.
 */
export function nextParams(query: TableQuery, page: number, change: TableChange, defaults: TableDefaults): TableParams {
    let { search, sort, direction, per_page } = query;
    let filters = { ...query.filters };
    let nextPage = 1;

    if ('search' in change) {
        search = change.search.trim();
    } else if ('filter' in change) {
        if (change.value === null || change.value === '') {
            delete filters[change.filter];
        } else {
            filters[change.filter] = change.value;
        }
    } else if ('sort' in change) {
        const current = sort ?? defaults.sort;
        direction = current === change.sort ? (direction === 'asc' ? 'desc' : 'asc') : 'asc';
        sort = change.sort;
    } else if ('page' in change) {
        nextPage = Math.max(1, Math.floor(change.page));
    } else if ('per_page' in change) {
        per_page = change.per_page;
    } else {
        search = '';
        filters = {};
    }

    const params: TableParams = {};
    if (search !== '') params.search = search;
    if (Object.keys(filters).length > 0) params.filter = filters;
    if ((sort ?? defaults.sort) !== defaults.sort || direction !== defaults.direction) {
        if (sort !== null) params.sort = sort;
        params.direction = direction;
    }
    if (nextPage > 1) params.page = nextPage;
    if (per_page !== PER_PAGE[0]) params.per_page = per_page;

    return params;
}

/** First and last row numbers shown, for "26–50 of 112". */
export function rowRange(page: Pick<TablePage<unknown>, 'page' | 'per_page' | 'total'>): { from: number; to: number } {
    if (page.total === 0) {
        return { from: 0, to: 0 };
    }
    const from = (page.page - 1) * page.per_page + 1;

    return { from, to: Math.min(page.page * page.per_page, page.total) };
}

/** The aria-sort value of a column header. */
export function ariaSort(query: TableQuery, defaults: TableDefaults, column: string): 'ascending' | 'descending' | 'none' {
    const sort = query.sort ?? defaults.sort;
    if (sort !== column) {
        return 'none';
    }

    return query.direction === 'asc' ? 'ascending' : 'descending';
}

/**
 * The page numbers a pager shows: the first, the last, and two either side of the current page,
 * with a gap (null) where pages are left out. 1 2 3 4 5 … 12
 */
export function pageWindow(page: number, last: number): (number | null)[] {
    const shown = new Set([1, last, page - 2, page - 1, page, page + 1, page + 2].filter((n) => n >= 1 && n <= last));
    // Near an end, show five in a row rather than a gap of one page.
    for (const n of page <= 3 ? [2, 3, 4, 5] : page >= last - 2 ? [last - 1, last - 2, last - 3, last - 4] : []) {
        if (n >= 1 && n <= last) {
            shown.add(n);
        }
    }
    const sorted = [...shown].sort((a, b) => a - b);
    const out: (number | null)[] = [];
    sorted.forEach((n, i) => {
        const before = sorted[i - 1];
        if (i > 0 && before !== undefined && n - before > 1) {
            out.push(n - before === 2 ? before + 1 : null);
        }
        out.push(n);
    });

    return out;
}
