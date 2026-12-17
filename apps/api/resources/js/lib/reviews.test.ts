import { describe, expect, it } from 'vitest';
import { reviewQueues, starsOf } from './reviews';

describe('the reviews queue (K-5-09)', () => {
    it('offers the held, reported and hidden queues, in that order', () => {
        expect(reviewQueues).toEqual(['held', 'reported', 'hidden']);
    });

    it('draws five stars with the given ones filled', () => {
        expect(starsOf(4)).toBe('★★★★☆');
        expect(starsOf(1)).toBe('★☆☆☆☆');
        expect(starsOf(5)).toBe('★★★★★');
        expect(starsOf(9)).toBe('★★★★★');
        expect(starsOf(-1)).toBe('☆☆☆☆☆');
    });
});
