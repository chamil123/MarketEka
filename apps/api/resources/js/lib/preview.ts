/**
 * The posting-form preview of the categories editor (K-1-22). The form comes from the server in
 * all three languages; the server also checks the values (the same engine ads are saved with,
 * K-1-21) and says which fields are shown and required. These helpers only arrange what it sends.
 */
export type Labels = Record<string, string>;

export type PreviewField = {
    key: string;
    type: 'select' | 'multiselect' | 'dependent_select' | 'integer' | 'decimal' | 'year' | 'boolean' | 'text' | 'date' | 'location';
    labels: Labels;
    help: Labels | null;
    group: string;
    units: { key: string; labels: Labels }[];
    validation: Record<string, number | string>;
    depends_on: string | null;
    private: boolean;
    options: { value: string; labels: Labels; parent: string | null }[];
};

export type PreviewForm = { ad_types: string[]; fields: PreviewField[] };

export type CheckResult = {
    valid: boolean;
    values: Record<string, unknown>;
    errors: Record<string, string>;
    visible: string[];
    required: string[];
};

/** The order of the form's sections (FieldGroup on the server). */
export const GROUP_ORDER = ['basics', 'details', 'features', 'extras', 'private'];

/** Text in the language previewed, else English. */
export function text(labels: Labels | null | undefined, locale: string): string {
    if (!labels) return '';

    return labels[locale] || labels.en || '';
}

/** The choices to offer: a dependent field (model) offers only those of the chosen parent (brand). */
export function optionsFor(field: PreviewField, values: Record<string, unknown>): PreviewField['options'] {
    if (field.depends_on === null) return field.options;
    const parent = values[field.depends_on];

    return typeof parent === 'string' && parent !== '' ? field.options.filter((o) => o.parent === parent) : [];
}

/** Fields by section, in form order, keeping only those shown (all of them until the server has answered). */
export function sections(fields: PreviewField[], visible: string[] | null): { group: string; fields: PreviewField[] }[] {
    const shown = fields.filter((f) => visible === null || visible.includes(f.key));
    const groups = [...GROUP_ORDER, ...new Set(shown.map((f) => f.group).filter((g) => !GROUP_ORDER.includes(g)))];

    return groups.map((group) => ({ group, fields: shown.filter((f) => f.group === group) })).filter((s) => s.fields.length > 0);
}

/** New values after one field changes: a field that depends on it (model on brand) starts again. */
export function change(fields: PreviewField[], values: Record<string, unknown>, key: string, value: unknown): Record<string, unknown> {
    const next: Record<string, unknown> = { ...values, [key]: value };
    for (const field of fields) {
        if (field.depends_on === key && values[key] !== value) {
            delete next[field.key];
        }
    }

    return next;
}
