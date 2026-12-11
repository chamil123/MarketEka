import { describe, expect, it } from 'vitest';
import { reportAboutKey, waitingFirst } from './reports';

describe('the reports queue (K-4-08)', () => {
    it('heads a case by what was reported', () => {
        expect(reportAboutKey('conversation')).toBe('moderation.reports.one_conversation');
        expect(reportAboutKey('ad')).toBe('moderation.reports.one_ad');
        expect(reportAboutKey('member')).toBe('moderation.reports.one_member');
    });

    it('shows the reports still waiting first, keeping their order', () => {
        const reports = [
            { id: 'c', status: 'dismissed' as const },
            { id: 'b', status: 'open' as const },
            { id: 'a', status: 'actioned' as const },
            { id: 'z', status: 'open' as const },
        ];
        expect(waitingFirst(reports).map((report) => report.id)).toEqual(['b', 'z', 'c', 'a']);
        expect(reports.map((report) => report.id)).toEqual(['c', 'b', 'a', 'z']);
    });
});
