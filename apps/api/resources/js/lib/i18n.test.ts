import { describe, expect, it } from 'vitest';
import { has, translate, type Dictionary } from './i18n';

const dictionary: Dictionary = {
    common: { signed_in_as: ':name ලෙස පුරනය වී ඇත' },
    table: { results: ':from–:to of :total', page: 'Page :page of :pages' },
    plain: 'Plain',
};

describe('translate', () => {
    it('finds nested keys', () => {
        expect(translate(dictionary, 'plain')).toBe('Plain');
        expect(translate(dictionary, 'common.signed_in_as', { name: 'Nimal' })).toBe('Nimal ලෙස පුරනය වී ඇත');
    });

    it('fills every placeholder, keeping names that start alike apart', () => {
        expect(translate(dictionary, 'table.results', { from: 26, to: 50, total: 112 })).toBe('26–50 of 112');
        expect(translate(dictionary, 'table.page', { page: 2, pages: 5 })).toBe('Page 2 of 5');
    });

    it('leaves unknown placeholders and returns the key when text is missing', () => {
        expect(translate(dictionary, 'table.page', { page: 2 })).toBe('Page 2 of :pages');
        expect(translate(dictionary, 'nope.missing')).toBe('nope.missing');
        expect(translate(dictionary, 'common')).toBe('common');
        expect(has(dictionary, 'plain')).toBe(true);
        expect(has(dictionary, 'nope')).toBe(false);
    });
});
