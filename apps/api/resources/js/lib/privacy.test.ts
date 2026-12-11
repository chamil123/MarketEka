import { describe, expect, it } from 'vitest';
import { fileSize } from './privacy';

describe('fileSize', () => {
    it('reads as bytes, kilobytes or megabytes', () => {
        expect(fileSize(900)).toBe('900 B');
        expect(fileSize(840_000)).toBe('820 KB');
        expect(fileSize(3_565_158)).toBe('3.4 MB');
    });
});
