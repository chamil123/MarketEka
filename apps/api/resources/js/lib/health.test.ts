import { describe, expect, it } from 'vitest';
import { formatValue, targetText, trend } from './health';

const t = (key: string, params?: Record<string, string | number>) => (params ? `${key}(${Object.values(params).join(',')})` : key);

describe('formatValue', () => {
    it('writes counts, minutes and shares in the staff member\'s language, and a dash for none', () => {
        expect(formatValue(1204, 'count', 'en', t)).toBe('1,204');
        expect(formatValue(12.46, 'minutes', 'en', t)).toBe('health.minutes(12.5)');
        expect(formatValue(0.4237, 'share', 'en', t)).toBe('42.4%');
        expect(formatValue(1, 'share', 'en', t)).toBe('100%');
        expect(formatValue(null, 'count', 'en', t)).toBe('—');
        expect(formatValue(2450, 'ms', 'en', t)).toBe('health.seconds(2.45)');
        expect(formatValue(0.0834, 'number', 'en', t)).toBe('0.083');
        expect(formatValue(2500, 'count', 'ta', t)).toMatch(/2.?500/);
    });
});

describe('trend', () => {
    it('says whether a figure moved the good way since the period before', () => {
        expect(trend({ now: false, value: 25, previous: 40, better: 'down' })).toBe('better');
        expect(trend({ now: false, value: 0.3, previous: 0.5, better: 'up' })).toBe('worse');
        expect(trend({ now: false, value: 7, previous: 7, better: 'up' })).toBe('same');
    });

    it('compares nothing for a figure of now, a missing value, or one with no good direction', () => {
        expect(trend({ now: true, value: 3, previous: null, better: null })).toBeNull();
        expect(trend({ now: false, value: null, previous: 4, better: 'up' })).toBeNull();
        expect(trend({ now: false, value: 5, previous: null, better: 'up' })).toBeNull();
        expect(trend({ now: false, value: 5, previous: 4, better: null })).toBeNull();
    });
});

describe('targetText', () => {
    it('names the target in the figure\'s own unit', () => {
        expect(targetText({ target: { max: 30 }, kind: 'minutes' }, 'en', t)).toBe('health.target_max(health.minutes(30))');
        expect(targetText({ target: { min: 0.4 }, kind: 'share' }, 'en', t)).toBe('health.target_min(40%)');
        expect(targetText({ target: null, kind: 'count' }, 'en', t)).toBeNull();
    });
});
