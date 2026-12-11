import { describe, expect, it } from 'vitest';
import { shapesOf } from './icons';

describe('shapesOf', () => {
    it('keeps flat shapes with their geometry and paint, under React names', () => {
        expect(
            shapesOf({
                key: 'car',
                label: 'Car',
                view_box: '0 0 48 48',
                shapes: [{ el: 'circle', cx: '14', cy: '35', r: '5', fill: '#334155', 'stroke-width': '1.5', 'fill-opacity': '.5' }],
            }),
        ).toEqual([{ el: 'circle', props: { cx: '14', cy: '35', r: '5', fill: '#334155', strokeWidth: '1.5', fillOpacity: '.5' } }]);
    });

    it('drops anything that could run or load something', () => {
        const shapes = shapesOf({
            key: 'bad',
            label: 'Bad',
            view_box: '0 0 48 48',
            shapes: [
                { el: 'script', d: 'alert(1)' },
                { el: 'image', href: 'https://example.com/x.png' },
                { el: 'path', d: 'M0 0h4', onclick: 'alert(1)', style: 'fill:red', fill: 'url(https://example.com/#x)', href: '#x' },
                { el: '__proto__', d: 'M0 0' },
            ],
        });

        expect(shapes).toEqual([{ el: 'path', props: { d: 'M0 0h4' } }]);
    });
});
