/** A moderator's ready note to a seller (K-L-04), in the three languages. */
export type Reply = {
    key: string;
    /** The rule it is offered with; null: any rule. */
    rule_code: string | null;
    text: { en: string; si: string; ta: string };
};

export type Language = keyof Reply['text'];

/** The replies to offer with a rule: its own first, then those for any rule. None before a rule is chosen. */
export function repliesFor(replies: Reply[], code: string | null | undefined): Reply[] {
    if (!code) return [];
    return [...replies.filter((reply) => reply.rule_code === code), ...replies.filter((reply) => reply.rule_code === null)];
}

/** The language a seller reads, as a reply has it; English for anything else. */
export function languageOf(locale: string | null | undefined): Language {
    return locale === 'si' || locale === 'ta' ? locale : 'en';
}
