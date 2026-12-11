/** The queues the risk rules put ads in (K-2-17), in the order staff work them. */
export type ReviewQueue = 'high_risk' | 'new_seller' | 'standard';

/**
 * The translation key of an ad's queue. An ad the risk rules have not read yet has none: it shows
 * as "not checked yet", and the server works it as high risk.
 */
export function queueLabelKey(queue: ReviewQueue | null): string {
    return `moderation.queues.${queue ?? 'unchecked'}`;
}

/** What a key does on the moderation console (K-2-20): A approve, R return, X remove, N next. */
export type Shortcut = 'approve' | 'return' | 'remove' | 'next';

const KEYS: Record<string, Shortcut> = { a: 'approve', r: 'return', x: 'remove', n: 'next' };

/**
 * The shortcut a key press means, or null: never while typing in a field, never with Ctrl, Alt
 * or Cmd (the browser's own keys), never while a dialog is open.
 */
export function shortcutFor(press: { key: string; ctrlKey?: boolean; altKey?: boolean; metaKey?: boolean; target?: { tagName?: string; isContentEditable?: boolean } | null }, dialogOpen = false): Shortcut | null {
    if (dialogOpen || press.ctrlKey || press.altKey || press.metaKey) return null;
    const tag = press.target?.tagName?.toLowerCase();
    if (tag === 'input' || tag === 'textarea' || tag === 'select' || press.target?.isContentEditable) return null;

    return KEYS[press.key.toLowerCase()] ?? null;
}
