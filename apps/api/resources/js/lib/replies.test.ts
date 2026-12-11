import { describe, expect, it } from 'vitest';
import { languageOf, repliesFor, type Reply } from './replies';

const reply = (key: string, rule_code: string | null): Reply => ({ key, rule_code, text: { en: key, si: `${key}-si`, ta: `${key}-ta` } });
const replies = [reply('any_unclear', null), reply('c04_contact', 'C04'), reply('c06_text', 'C06'), reply('c04_not_own', 'C04')];

describe('repliesFor', () => {
    it("offers a rule's own replies first, then those for any rule, and none before a rule is chosen", () => {
        expect(repliesFor(replies, 'C04').map((r) => r.key)).toEqual(['c04_contact', 'c04_not_own', 'any_unclear']);
        expect(repliesFor(replies, 'P01').map((r) => r.key)).toEqual(['any_unclear']);
        expect(repliesFor(replies, '')).toEqual([]);
        expect(repliesFor(replies, undefined)).toEqual([]);
    });
});

describe('languageOf', () => {
    it("writes to the seller in the language they read, English when it is not known", () => {
        expect(languageOf('si')).toBe('si');
        expect(languageOf('ta')).toBe('ta');
        expect(languageOf('en')).toBe('en');
        expect(languageOf(null)).toBe('en');
        expect(languageOf('fr')).toBe('en');
    });
});
