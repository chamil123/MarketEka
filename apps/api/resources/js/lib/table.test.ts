import { describe, expect, it } from 'vitest';
import { ariaSort, nextParams, pageWindow, rowRange, type TableDefaults, type TableQuery } from './table';

const defaults: TableDefaults = { sort: 'name', direction: 'asc' };
const start: TableQuery = { search: '', filters: {}, sort: 'name', direction: 'asc', per_page: 25 };

describe('nextParams', () => {
    it('leaves defaults out of the URL', () => {
        expect(nextParams(start, 1, { page: 1 }, defaults)).toEqual({});
    });

    it('goes back to page 1 when the search or a filter changes', () => {
        expect(nextParams(start, 3, { search: '  nimal ' }, defaults)).toEqual({ search: 'nimal' });
        expect(nextParams(start, 3, { filter: 'status', value: 'active' }, defaults)).toEqual({ filter: { status: 'active' } });
        expect(nextParams(start, 1, { page: 4 }, defaults)).toEqual({ page: 4 });
    });

    it('removes a filter set back to "all", and clears everything at once', () => {
        const filtered: TableQuery = { ...start, search: 'x', filters: { status: 'active', role: 'support' } };
        expect(nextParams(filtered, 1, { filter: 'status', value: null }, defaults)).toEqual({ search: 'x', filter: { role: 'support' } });
        expect(nextParams(filtered, 2, { clear: true }, defaults)).toEqual({});
    });

    it('toggles the direction on the same column and starts ascending on another', () => {
        expect(nextParams(start, 1, { sort: 'name' }, defaults)).toEqual({ sort: 'name', direction: 'desc' });
        expect(nextParams({ ...start, direction: 'desc' }, 1, { sort: 'name' }, defaults)).toEqual({});
        expect(nextParams({ ...start, direction: 'desc' }, 1, { sort: 'email' }, defaults)).toEqual({ sort: 'email', direction: 'asc' });
    });

    it('keeps the page size unless it is the first one', () => {
        expect(nextParams(start, 2, { per_page: 50 }, defaults)).toEqual({ per_page: 50 });
        expect(nextParams({ ...start, per_page: 50 }, 1, { page: 2 }, defaults)).toEqual({ page: 2, per_page: 50 });
    });

    it('works for lists sorted newest first with no column', () => {
        const newest: TableDefaults = { sort: null, direction: 'desc' };
        const audit: TableQuery = { ...start, sort: null, direction: 'desc' };
        expect(nextParams(audit, 1, { filter: 'actor_type', value: 'staff' }, newest)).toEqual({ filter: { actor_type: 'staff' } });
    });
});

describe('rowRange and ariaSort', () => {
    it('counts the rows shown', () => {
        expect(rowRange({ page: 2, per_page: 25, total: 112 })).toEqual({ from: 26, to: 50 });
        expect(rowRange({ page: 5, per_page: 25, total: 112 })).toEqual({ from: 101, to: 112 });
        expect(rowRange({ page: 1, per_page: 25, total: 0 })).toEqual({ from: 0, to: 0 });
    });

    it('marks the sorted column', () => {
        expect(ariaSort(start, defaults, 'name')).toBe('ascending');
        expect(ariaSort({ ...start, direction: 'desc' }, defaults, 'name')).toBe('descending');
        expect(ariaSort(start, defaults, 'email')).toBe('none');
    });
});

describe('pageWindow', () => {
    it('shows every page of a short list', () => {
        expect(pageWindow(1, 1)).toEqual([1]);
        expect(pageWindow(2, 5)).toEqual([1, 2, 3, 4, 5]);
    });

    it('keeps the first, the last and the pages around the current one, with gaps', () => {
        expect(pageWindow(1, 12)).toEqual([1, 2, 3, 4, 5, null, 12]);
        expect(pageWindow(6, 12)).toEqual([1, null, 4, 5, 6, 7, 8, null, 12]);
        expect(pageWindow(12, 12)).toEqual([1, null, 8, 9, 10, 11, 12]);
    });

    it('shows a single left-out page instead of a gap', () => {
        expect(pageWindow(4, 12)).toEqual([1, 2, 3, 4, 5, 6, null, 12]);
    });
});
