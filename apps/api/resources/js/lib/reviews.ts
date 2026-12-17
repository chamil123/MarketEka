/** The reviews queues (K-5-09), in the order their tabs show: Trust's ReviewModeration::QUEUES. */
export const reviewQueues = ['held', 'reported', 'hidden'] as const;

export type ReviewQueue = (typeof reviewQueues)[number];

/** A review as the queue shows it: as written, with what staff need to decide. */
export type StaffReviewRow = {
    id: string;
    rating: number;
    tags: string[];
    body: string | null;
    lang: string | null;
    status: 'published' | 'held' | 'hidden';
    hold: string | null;
    rule: { code: string; title: string } | null;
    reports: number;
    reported_at: string | null;
    reply: string | null;
    evidence: 'chat' | 'reveal';
    written_at: string;
    decided_at: string | null;
    ad: { title: string; url: string } | null;
    seller: { name: string; url: string } | null;
    reviewer: { name: string; url: string } | null;
    urls: { publish: string; keep: string; hide: string };
};

/** Five stars, the given ones filled: "★★★☆☆". Out-of-range ratings are clamped. */
export function starsOf(rating: number): string {
    const filled = Math.min(5, Math.max(0, Math.round(rating)));

    return '★'.repeat(filled) + '☆'.repeat(5 - filled);
}
