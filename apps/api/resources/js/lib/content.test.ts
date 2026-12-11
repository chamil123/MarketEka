import { describe, expect, it } from 'vitest';
import { languageFields, languageValues } from './content';

const t = (key: string) => key;

describe('languageFields', () => {
    it('groups each text under its language, in English, Sinhala and Tamil, with help once', () => {
        const fields = languageFields(t, [
            { name: 'title', width: 'half', maxLength: 160, help: 'One line' },
            { name: 'body', type: 'textarea', rows: 12 },
        ]);

        expect(fields.map((field) => field.name)).toEqual([
            'heading_en', 'title_en', 'body_en',
            'heading_si', 'title_si', 'body_si',
            'heading_ta', 'title_ta', 'body_ta',
        ]);
        expect(fields.filter((field) => field.type === 'heading').map((field) => field.label)).toEqual(['content.languages.en', 'content.languages.si', 'content.languages.ta']);
        expect(fields.find((field) => field.name === 'title_si')).toMatchObject({ lang: 'si', width: 'half', maxLength: 160, help: undefined });
        expect(fields.find((field) => field.name === 'title_en')).toMatchObject({ lang: 'en', help: 'One line' });
        expect(fields.find((field) => field.name === 'body_ta')).toMatchObject({ type: 'textarea', rows: 12, lang: 'ta' });
    });
});

describe('languageValues', () => {
    it('fills each language from the record, and empty where there is nothing', () => {
        expect(languageValues(['title'], { title_en: 'Help', title_si: 'උදවු', title_ta: null }, '')).toEqual({ title_en: 'Help', title_si: 'උදවු', title_ta: '' });
        expect(languageValues(['checklist'], null, [] as string[])).toEqual({ checklist_en: [], checklist_si: [], checklist_ta: [] });
    });
});
