import type { Field } from '@/kit/FormBuilder';
import { fieldLabel } from './catalogue';
import type { Params } from './i18n';

type T = (key: string, params?: Params) => string;

/** The site's languages, in the order the content forms show them. */
export const LANGUAGES = ['en', 'si', 'ta'] as const;

export type Language = (typeof LANGUAGES)[number];

/** One text of a page, a topic or a rule: written once in each language (`title` → title_en, title_si, title_ta). */
export type TextSpec = Omit<Field, 'name' | 'label' | 'lang'> & { name: string; help?: string };

/**
 * The form's fields grouped by language (K-4-21): a heading for each language, then its texts,
 * each with the language as `lang`, so the browser picks the right font and spelling. Help is
 * shown once, under the English field.
 */
export function languageFields(t: T, specs: TextSpec[]): Field[] {
    return LANGUAGES.flatMap((language): Field[] => [
        { name: `heading_${language}`, label: t(`content.languages.${language}`), type: 'heading' },
        ...specs.map(
            (spec): Field => ({
                ...spec,
                name: `${spec.name}_${language}`,
                label: fieldLabel(t, `${spec.name}_${language}`),
                lang: language,
                help: language === 'en' ? spec.help : undefined,
            }),
        ),
    ]);
}

/** A form's starting values: each text in each language, from the record or empty. */
export function languageValues<V>(names: string[], record: Record<string, unknown> | null, empty: V): Record<string, V> {
    const values: Record<string, V> = {};
    for (const name of names) {
        for (const language of LANGUAGES) {
            const key = `${name}_${language}`;
            const value = record?.[key];
            values[key] = value === null || value === undefined ? empty : (value as V);
        }
    }

    return values;
}
