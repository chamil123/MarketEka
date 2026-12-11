import type { Params } from './i18n';

type T = (key: string, params?: Params) => string;

/** One figure of the health dashboard (K-4-22), as HealthController sends it. */
export type Figure = {
    key: string;
    label: string;
    help: string | null;
    /** count, minutes, share (0 to 1), ms (shown in seconds), or number (a score, such as CLS). */
    kind: 'count' | 'minutes' | 'share' | 'ms' | 'number';
    /** How things stand now, not over the period: no comparison. */
    now: boolean;
    value: number | null;
    previous: number | null;
    /** Which way is good, for the comparison; null when neither. */
    better: 'up' | 'down' | null;
    target: { min?: number; max?: number } | null;
    met: boolean | null;
};

/** The staff member's language as Intl knows it, with Sri Lankan conventions. */
export function intlLocale(locale: string): string {
    return `${locale}-LK`;
}

/** A value as the dashboard writes it: "1,204", "12.5 min", "42%", "2.4 s", "0.08"; a dash when there is none. */
export function formatValue(value: number | null, kind: Figure['kind'], locale: string, t: T): string {
    if (value === null) {
        return '—';
    }
    const intl = intlLocale(locale);
    if (kind === 'share') {
        return new Intl.NumberFormat(intl, { style: 'percent', maximumFractionDigits: 1 }).format(value);
    }
    if (kind === 'ms') {
        return t('health.seconds', { value: new Intl.NumberFormat(intl, { maximumFractionDigits: 2 }).format(value / 1000) });
    }
    if (kind === 'number') {
        return new Intl.NumberFormat(intl, { maximumFractionDigits: 3 }).format(value);
    }
    const number = new Intl.NumberFormat(intl, { maximumFractionDigits: kind === 'minutes' ? 1 : 0 }).format(value);

    return kind === 'minutes' ? t('health.minutes', { value: number }) : number;
}

/**
 * Whether the figure moved the good way since the period before: better, worse, same, or null when
 * there is nothing to compare (a "now" figure, no value, or no good direction).
 */
export function trend(figure: Pick<Figure, 'now' | 'value' | 'previous' | 'better'>): 'better' | 'worse' | 'same' | null {
    if (figure.now || figure.value === null || figure.previous === null || figure.better === null) {
        return null;
    }
    if (figure.value === figure.previous) {
        return 'same';
    }
    const up = figure.value > figure.previous;

    return up === (figure.better === 'up') ? 'better' : 'worse';
}

/** "Target: at most 30 min", "Target: at least 40%"; null when the figure has no target. */
export function targetText(figure: Pick<Figure, 'target' | 'kind'>, locale: string, t: T): string | null {
    if (figure.target === null) {
        return null;
    }
    if (figure.target.min !== undefined) {
        return t('health.target_min', { value: formatValue(figure.target.min, figure.kind, locale, t) });
    }
    if (figure.target.max !== undefined) {
        return t('health.target_max', { value: formatValue(figure.target.max, figure.kind, locale, t) });
    }

    return null;
}
