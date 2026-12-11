import { describe, expect, it } from 'vitest';
import { change, optionsFor, sections, text, type PreviewField } from './preview';

function field(key: string, group: string, extra: Partial<PreviewField> = {}): PreviewField {
    return { key, type: 'text', labels: { en: key }, help: null, group, units: [], validation: {}, depends_on: null, private: false, options: [], ...extra };
}

const brand = field('vehicle_brand', 'basics', {
    type: 'select',
    options: [
        { value: 'toyota', labels: { en: 'Toyota', si: 'ටොයෝටා' }, parent: null },
        { value: 'honda', labels: { en: 'Honda' }, parent: null },
    ],
});
const model = field('vehicle_model', 'basics', {
    type: 'dependent_select',
    depends_on: 'vehicle_brand',
    options: [
        { value: 'toyota_axio', labels: { en: 'Axio' }, parent: 'toyota' },
        { value: 'honda_fit', labels: { en: 'Fit' }, parent: 'honda' },
    ],
});
const chassis = field('chassis_no', 'private');
const colour = field('colour', 'details');

describe('the form preview', () => {
    it('shows text in the language previewed, else English', () => {
        expect(text({ en: 'Toyota', si: 'ටොයෝටා' }, 'si')).toBe('ටොයෝටා');
        expect(text({ en: 'Honda', si: '' }, 'si')).toBe('Honda');
        expect(text(null, 'ta')).toBe('');
    });

    it('offers a model only of the chosen brand, and none before a brand is chosen', () => {
        expect(optionsFor(model, {}).map((o) => o.value)).toEqual([]);
        expect(optionsFor(model, { vehicle_brand: 'toyota' }).map((o) => o.value)).toEqual(['toyota_axio']);
        expect(optionsFor(brand, {}).map((o) => o.value)).toEqual(['toyota', 'honda']);
    });

    it('groups shown fields by section, in the form order', () => {
        const fields = [chassis, colour, brand, model];
        expect(sections(fields, null).map((s) => [s.group, s.fields.map((f) => f.key)])).toEqual([
            ['basics', ['vehicle_brand', 'vehicle_model']],
            ['details', ['colour']],
            ['private', ['chassis_no']],
        ]);
        expect(sections(fields, ['vehicle_brand', 'chassis_no']).map((s) => s.group)).toEqual(['basics', 'private']);
    });

    it('clears the model when the brand changes, and only then', () => {
        const values = { vehicle_brand: 'toyota', vehicle_model: 'toyota_axio', colour: 'white' };
        expect(change([brand, model, colour], values, 'vehicle_brand', 'honda')).toEqual({ vehicle_brand: 'honda', colour: 'white' });
        expect(change([brand, model, colour], values, 'vehicle_brand', 'toyota')).toEqual(values);
        expect(change([brand, model, colour], values, 'colour', 'black')).toEqual({ ...values, colour: 'black' });
    });
});
