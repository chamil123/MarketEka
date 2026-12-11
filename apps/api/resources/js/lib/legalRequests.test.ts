import { describe, expect, it } from 'vitest';
import { targetActions, type TargetState } from './legalRequests';

const ad = (status: string | null, acted_at: string | null = null): TargetState => ({ type: 'ad', acted_at, status, copy_state: null });
const member = (copy_state: TargetState['copy_state'], status: string | null = 'active'): TargetState => ({ type: 'member', acted_at: copy_state ? '6 Dec 2026' : null, status, copy_state });

describe('targetActions', () => {
    it('takes down an ad that can still come back on the site, once, while the request is open', () => {
        expect(targetActions(ad('live'), true).takeDown).toBe(true);
        expect(targetActions(ad('pending_review'), true).takeDown).toBe(true);
        expect(targetActions(ad('expired'), true).takeDown).toBe(true);
        expect(targetActions(ad('live', '6 Dec 2026'), true).takeDown).toBe(false);
        expect(targetActions(ad('removed'), true).takeDown).toBe(false);
        expect(targetActions(ad('sold'), true).takeDown).toBe(false);
        expect(targetActions(ad('live'), false).takeDown).toBe(false);
    });

    it('prepares a member copy unless one is waiting or ready, and downloads a ready one even once closed', () => {
        expect(targetActions(member(null), true)).toEqual({ takeDown: false, copy: true, download: false });
        expect(targetActions(member({ ready: false, preparing: true }), true)).toEqual({ takeDown: false, copy: false, download: false });
        expect(targetActions(member({ ready: true, preparing: false }), false)).toEqual({ takeDown: false, copy: false, download: true });
        expect(targetActions(member({ ready: false, preparing: false }), true).copy).toBe(true);
        expect(targetActions(member(null, null), true).copy).toBe(false);
    });

    it('offers nothing for a conversation: it is held, and disclosed through its members', () => {
        expect(targetActions({ type: 'conversation', acted_at: null, status: null, copy_state: null }, true)).toEqual({ takeDown: false, copy: false, download: false });
    });
});
