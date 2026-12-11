/** The legal request pages' small helpers (K-4-20). */

export const heldClass = 'rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-950 dark:text-amber-200';

export type TargetType = 'member' | 'ad' | 'conversation';

export type TargetState = {
    type: TargetType;
    /** Taken down, or a copy asked for: when. */
    acted_at: string | null;
    /** The ad's status (Listings) or the member's (Identity); null when no longer found. */
    status: string | null;
    copy_state: { ready: boolean; preparing: boolean } | null;
};

/** Staff can remove an ad from these states (Listings' ListingStatus): not once sold, removed or deleted. */
const REMOVABLE = ['draft', 'pending_review', 'returned', 'live', 'paused', 'expired'];

/**
 * What staff can do to one thing a request names, while the request is open: take an ad down
 * that can still come back on the site (once), prepare a copy of a member's data (again only once the last one has
 * expired), download a copy that is ready (also after the request is closed, until it expires).
 */
export function targetActions(target: TargetState, open: boolean): { takeDown: boolean; copy: boolean; download: boolean } {
    const removable = target.status !== null && REMOVABLE.includes(target.status);
    const copyWaiting = target.copy_state !== null && (target.copy_state.preparing || target.copy_state.ready);

    return {
        takeDown: open && target.type === 'ad' && target.acted_at === null && removable,
        copy: open && target.type === 'member' && target.status !== null && !copyWaiting,
        download: target.type === 'member' && target.copy_state?.ready === true,
    };
}
