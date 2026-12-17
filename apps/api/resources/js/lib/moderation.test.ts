import { describe, expect, it } from 'vitest';
import { queueLabelKey, shortcutFor, signedPoints } from './moderation';

describe('the moderation queues (K-2-17)', () => {
    it('labels each queue, and an ad not read by the risk rules yet as not checked', () => {
        expect(queueLabelKey('high_risk')).toBe('moderation.queues.high_risk');
        expect(queueLabelKey('new_seller')).toBe('moderation.queues.new_seller');
        expect(queueLabelKey('standard')).toBe('moderation.queues.standard');
        expect(queueLabelKey(null)).toBe('moderation.queues.unchecked');
    });
});

describe('the seller risk score (K-7-10)', () => {
    it('shows a line\'s points with their sign, so staff see what raised the score and what lowered it', () => {
        expect(signedPoints(15)).toBe('+15');
        expect(signedPoints(-10)).toBe('−10');
        expect(signedPoints(0)).toBe('+0');
    });
});

describe('the moderation console keys (K-2-20)', () => {
    it('maps A, R, X and N, in either case', () => {
        expect(['a', 'R', 'x', 'N'].map((key) => shortcutFor({ key, target: { tagName: 'BODY' } }))).toEqual(['approve', 'return', 'remove', 'next']);
        expect(shortcutFor({ key: 'q', target: { tagName: 'BODY' } })).toBeNull();
    });

    it('does nothing while typing, with a modifier, or while a dialog is open', () => {
        expect(shortcutFor({ key: 'a', target: { tagName: 'TEXTAREA' } })).toBeNull();
        expect(shortcutFor({ key: 'r', target: { tagName: 'SELECT' } })).toBeNull();
        expect(shortcutFor({ key: 'x', target: { tagName: 'DIV', isContentEditable: true } })).toBeNull();
        expect(shortcutFor({ key: 'r', ctrlKey: true, target: { tagName: 'BODY' } })).toBeNull();
        expect(shortcutFor({ key: 'a', metaKey: true, target: null })).toBeNull();
        expect(shortcutFor({ key: 'a', target: { tagName: 'BODY' } }, true)).toBeNull();
    });
});
