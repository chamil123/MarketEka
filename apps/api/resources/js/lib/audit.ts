import type { Params } from '@/lib/i18n';

type T = (key: string, params?: Params) => string;

export type EntrySummary = {
    id: number;
    url: string;
    at: string;
    actor: { type: string; id: number | null; name: string | null };
    action: string;
    subject: { type: string; id: string | null; name: string | null } | null;
    ip: string | null;
};

/** The action's label, or the action itself if it has none yet. */
export function actionLabel(t: T, action: string): string {
    return t(`audit.actions.${action}`) === `audit.actions.${action}` ? action : t(`audit.actions.${action}`);
}

export function actorLabel(t: T, actor: EntrySummary['actor']): string {
    const type = t(`audit.actor_types.${actor.type}`);
    if (actor.name !== null) return `${actor.name} (${type})`;

    return actor.id === null ? type : `${type} #${actor.id}`;
}

export function subjectLabel(t: T, subject: EntrySummary['subject']): string {
    if (subject === null) return '';
    const key = `audit.subject_types.${subject.type}`;
    const type = t(key) === key ? subject.type : t(key);

    return subject.name !== null ? `${subject.name} (${type} #${subject.id})` : `${type} #${subject.id ?? ''}`;
}
