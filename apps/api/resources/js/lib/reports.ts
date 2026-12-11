/** What a member reports: the other side of a conversation, an ad (K-4-08), or a member from their profile (K-2-13). */
export type ReportTarget = 'conversation' | 'ad' | 'member';

/** A report's state: waiting, or decided one of two ways. */
export type ReportStatus = 'open' | 'actioned' | 'dismissed';

/** The translation key of a case's heading: "Conversation about “…”" or "Ad “…”". */
export function reportAboutKey(target: ReportTarget): string {
    return `moderation.reports.one_${target}`;
}

/**
 * The reports to show first on a case: the ones still waiting, then the decided ones, each the
 * newest first (the server sends them the newest first).
 */
export function waitingFirst<R extends { status: ReportStatus }>(reports: R[]): R[] {
    return [...reports.filter((report) => report.status === 'open'), ...reports.filter((report) => report.status !== 'open')];
}
