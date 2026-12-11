/** The data-request tracker's small helpers (K-4-18). */

export const overdueClass = 'ms-2 rounded bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-800 dark:bg-red-950 dark:text-red-200';

/** A file's size as staff read it: "820 KB", "3.4 MB". Units are the same in every language. */
export function fileSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}
